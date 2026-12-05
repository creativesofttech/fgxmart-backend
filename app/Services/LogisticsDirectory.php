<?php

namespace App\Services;

use App\Models\Country;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LogisticsDirectory
{
    private float $lastRequest = 0;

    public function page(string $resource, array $query = []): array
    {
        $url = rtrim((string) config('logistics.url'), '/');
        $username = config('logistics.username');
        $password = config('logistics.password');
        if (!$username || !$password || !filter_var($url, FILTER_VALIDATE_URL)
            || (app()->isProduction() && !str_starts_with($url, 'https://'))) {
            throw new RuntimeException('Configure the Logistics backend URL and API credentials. Production requires HTTPS.');
        }
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $delay = (int) config('logistics.request_interval_ms', 1100) / 1000 - (microtime(true) - $this->lastRequest);
            if ($delay > 0) usleep((int) ($delay * 1000000));
            $this->lastRequest = microtime(true);
            $response = Http::acceptJson()->withBasicAuth($username, $password)
                ->connectTimeout(5)->timeout(25)->withoutRedirecting()
                ->get($url.'/api/v1/'.$resource, $query);
            if ($response->status() === 429 && $attempt < 2) {
                if (!app()->runningInConsole()) throw new RuntimeException('Logistics is busy. Retry destination validation shortly.', 429);
                sleep(min(60, max(1, (int) $response->header('Retry-After') ?: 60)));
                continue;
            }
            if (!$response->successful()) throw new RuntimeException('Logistics directory request failed (HTTP '.$response->status().').', $response->status());
            $payload = $response->json();
            $rules = [
                'data' => 'present|array', 'data.*.id' => 'required|integer|min:1|distinct',
                'meta.current_page' => 'required|integer|min:1', 'meta.last_page' => 'required|integer|min:1',
                'meta.total' => 'required|integer|min:0', 'meta.per_page' => 'required|integer|min:1|max:100',
            ];
            $rules += $resource === 'countries' ? [
                'data.*.title' => 'required|string|max:255', 'data.*.code' => 'required|string|max:8|distinct',
            ] : [
                'data.*.country_id' => 'required|integer|in:'.($query['country_id'] ?? 0),
                'data.*.zipcode' => 'required|string|max:20', 'data.*.area' => 'required|string|max:255',
                'data.*.is_metro' => 'required|boolean',
            ];
            if (!is_array($payload) || Validator::make($payload, $rules)->fails()) {
                throw new RuntimeException('Logistics returned an invalid directory response.');
            }
            return $payload;
        }
        throw new RuntimeException('Logistics request limit reached. Retry the sync later.');
    }

    public function all(string $resource, array $query = [], ?callable $progress = null): array
    {
        $rows = []; $seen = []; $lastPage = null; $total = null;
        for ($page = 1; ; $page++) {
            $result = $this->page($resource, [...$query, 'page' => $page, 'per_page' => 100]);
            $meta = $result['meta'];
            $lastPage ??= $meta['last_page']; $total ??= $meta['total'];
            if ($meta['current_page'] !== $page || $meta['last_page'] !== $lastPage || $meta['total'] !== $total || $page > $lastPage) {
                throw new RuntimeException('Logistics directory changed during pagination. Retry the sync.');
            }
            foreach ($result['data'] as $row) {
                if (isset($seen[$row['id']])) throw new RuntimeException('Duplicate Logistics ID across directory pages.');
                $seen[$row['id']] = true; $rows[] = $row;
            }
            if ($progress) $progress($resource, $page, $lastPage, count($rows));
            if ($page === $lastPage) break;
            if (!$result['data']) throw new RuntimeException('Incomplete Logistics directory page.');
        }
        if (count($rows) !== $total) throw new RuntimeException('Incomplete Logistics directory. Existing records were retained.');
        return $rows;
    }

    public function validateDestination(Country $country, string $zipcode): void
    {
        if (!$country->status || !$country->logistics_country_id) {
            throw ValidationException::withMessages(['country_id' => 'Select an active country from FGX Logistics.']);
        }
        try {
            // Exact lookup plus a one-row probe distinguishes an unknown postcode from no catalog.
            $match = $this->page('zipcodes', ['country_id' => $country->logistics_country_id, 'zipcode' => trim($zipcode), 'per_page' => 1]);
            if ($match['meta']['total'] > 0) return;
            $catalog = $this->page('zipcodes', ['country_id' => $country->logistics_country_id, 'per_page' => 1]);
        } catch (\Throwable $error) {
            if ($error->getCode() === 422) throw ValidationException::withMessages(['country_id' => 'This country is no longer active in FGX Logistics.']);
            abort(503, 'Unable to verify the destination with FGX Logistics. Please retry shortly.');
        }
        if ($catalog['meta']['total'] > 0 || \App\Models\Zipcode::where('country_id', $country->id)->exists()) {
            throw ValidationException::withMessages(['zipcode' => 'This zipcode is not active in the FGX Logistics directory.']);
        }
        // An empty active catalog does not establish courier serviceability.
    }
}
