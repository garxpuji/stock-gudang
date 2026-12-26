<?php

namespace App\Services;

use App\Exceptions\GoogleSheetsException;
use App\Models\Product;
use App\Models\Tool;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

class GoogleSheets
{
    public const PRODUCT_TAB = 'Stok Barang';

    public const TOOL_TAB = 'Peralatan Teknisi';

    /** Fixed ids find our tabs again after someone renames them. */
    private const PRODUCT_SHEET_ID = 731001;

    private const TOOL_SHEET_ID = 731002;

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const API_URL = 'https://sheets.googleapis.com/v4/spreadsheets/';

    private const PRODUCT_HEADERS = [
        'SKU', 'Nama Barang', 'Kategori', 'Lokasi', 'Satuan', 'Stok Fisik', 'Dicadangkan',
        'Bebas', 'Rusak', 'Stok Minimum', 'Status', 'Diperbarui',
    ];

    private const TOOL_HEADERS = [
        'Kode Aset', 'Nama Alat', 'Kategori', 'Merek / Model', 'Nomor Seri', 'Status', 'Kondisi',
        'Tim Pemegang', 'Kalibrasi Berikutnya', 'Audit Terakhir', 'Diperbarui',
    ];

    /** Email to share the spreadsheet with, or null when the key is not installed. */
    public function accountEmail(): ?string
    {
        return $this->credentials()['client_email'] ?? null;
    }

    /**
     * Replace both tabs in a single atomic request, so readers never see a half-written sheet.
     *
     * @return int number of products written
     */
    public function sync(string $spreadsheetId): int
    {
        $client = $this->http()->withToken($this->accessToken());
        $url = self::API_URL.$spreadsheetId;
        $tabs = $this->send(fn () => $client->get($url, ['fields' => 'sheets.properties(sheetId,title,gridProperties)']))
            ->collect('sheets')->pluck('properties');

        $products = $this->productRows();
        $this->send(fn () => $client->post($url.':batchUpdate', ['requests' => [
            ...$this->tabRequests($tabs, self::PRODUCT_SHEET_ID, self::PRODUCT_TAB, $products),
            ...$this->tabRequests($tabs, self::TOOL_SHEET_ID, self::TOOL_TAB, $this->toolRows()),
        ]]));

        return count($products) - 1;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $tabs  tabs already in the spreadsheet
     * @param  list<array{values: list<array<string, mixed>>}>  $rows  header row first
     * @return list<array<string, mixed>>
     */
    private function tabRequests(Collection $tabs, int $sheetId, string $title, array $rows): array
    {
        $tab = $tabs->firstWhere('sheetId', $sheetId) ?? $tabs->firstWhere('title', $title);
        $sheetId = $tab['sheetId'] ?? $sheetId;
        $columns = count($rows[0]['values']);
        $grid = [
            // Google requires at least one row below the frozen header.
            'rowCount' => max(count($rows), $tab['gridProperties']['rowCount'] ?? 0, 2),
            'columnCount' => max($columns, $tab['gridProperties']['columnCount'] ?? 0),
        ];
        $requests = $tab ? [[
            'updateSheetProperties' => [
                'properties' => ['sheetId' => $sheetId, 'gridProperties' => $grid],
                'fields' => 'gridProperties.rowCount,gridProperties.columnCount',
            ],
        ]] : [[
            'addSheet' => ['properties' => [
                'sheetId' => $sheetId, 'title' => $title, 'gridProperties' => $grid + ['frozenRowCount' => 1],
            ]],
        ], [
            'repeatCell' => [
                'range' => ['sheetId' => $sheetId, 'startRowIndex' => 0, 'endRowIndex' => 1],
                'cell' => ['userEnteredFormat' => ['textFormat' => ['bold' => true]]],
                'fields' => 'userEnteredFormat.textFormat.bold',
            ],
        ]];
        $requests[] = ['updateCells' => [
            // Cells of this range without a matching row are cleared by Google.
            'range' => ['sheetId' => $sheetId, 'startRowIndex' => 0, 'startColumnIndex' => 0, 'endColumnIndex' => $columns],
            'rows' => $rows,
            'fields' => 'userEnteredValue',
        ]];

        return $requests;
    }

    /**
     * @return list<array{values: list<array<string, mixed>>}>
     */
    private function productRows(): array
    {
        $rows = [$this->row(self::PRODUCT_HEADERS)];
        foreach (Product::with(['category', 'unit', 'location'])->orderBy('name')->orderBy('id')->get() as $product) {
            $rows[] = $this->row([
                $product->sku,
                $product->name,
                $product->category?->name,
                $product->location?->name,
                $product->unit?->abbreviation,
                (float) $product->stock,
                (float) $product->reserved_stock,
                $product->available_stock,
                (float) $product->damaged_stock,
                (float) $product->min_stock,
                $product->status_label,
                $product->updated_at?->format('d/m/Y H:i'),
            ]);
        }

        return $rows;
    }

    /**
     * @return list<array{values: list<array<string, mixed>>}>
     */
    private function toolRows(): array
    {
        $rows = [$this->row(self::TOOL_HEADERS)];
        foreach (Tool::with('currentTeam')->orderBy('asset_code')->get() as $tool) {
            $rows[] = $this->row([
                $tool->asset_code,
                $tool->name,
                $tool->category->label(),
                trim($tool->brand.' '.$tool->model),
                $tool->serial_number,
                $tool->status->label(),
                $tool->condition->label(),
                $tool->currentTeam?->name,
                $tool->calibration_due_at?->format('d/m/Y'),
                $tool->last_audited_at?->format('d/m/Y H:i'),
                $tool->updated_at?->format('d/m/Y H:i'),
            ]);
        }

        return $rows;
    }

    /**
     * Typed values keep text such as "=IMPORTDATA(...)" from running as a formula.
     *
     * @param  list<string|float|null>  $values
     * @return array{values: list<array<string, mixed>>}
     */
    private function row(array $values): array
    {
        return ['values' => array_map(fn (string|float|null $value) => [
            'userEnteredValue' => is_float($value) ? ['numberValue' => $value] : ['stringValue' => (string) $value],
        ], $values)];
    }

    private function accessToken(): string
    {
        $credentials = $this->credentials();
        $key = isset($credentials['client_email'], $credentials['private_key'])
            ? openssl_pkey_get_private($credentials['private_key']) : false;
        if (! $key) {
            throw new GoogleSheetsException('Kunci service account Google belum terpasang atau tidak bisa dibaca di server.');
        }

        $now = now()->getTimestamp();
        $unsigned = $this->encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$this->encode([
            'iss' => $credentials['client_email'],
            'scope' => 'https://www.googleapis.com/auth/spreadsheets',
            'aud' => self::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 600,
        ]);
        openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256);

        try {
            $response = $this->http()->asForm()->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned.'.'.$this->base64Url($signature),
            ]);
        } catch (Throwable) {
            throw new GoogleSheetsException('Koneksi ke Google gagal. Periksa jaringan server.', retryable: true);
        }
        if (! $response->successful() || ! is_string($response->json('access_token'))) {
            throw new GoogleSheetsException(
                'Google menolak kunci service account. Pastikan kuncinya masih aktif dan jam server benar.',
                retryable: $response->serverError() || $response->tooManyRequests(),
            );
        }

        return $response->json('access_token');
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->connectTimeout(5)->timeout(20);
    }

    /**
     * @param  callable(): Response  $request
     */
    private function send(callable $request): Response
    {
        try {
            $response = $request();
        } catch (Throwable) {
            throw new GoogleSheetsException('Koneksi ke Google Sheets gagal. Periksa jaringan server.', retryable: true);
        }
        if ($response->successful()) {
            return $response;
        }

        throw new GoogleSheetsException(match (true) {
            str_contains($response->body(), 'SERVICE_DISABLED') => 'Google Sheets API belum diaktifkan di project Google Cloud.',
            $response->status() === 403 => 'Service account belum punya akses Editor ke spreadsheet ini.',
            $response->status() === 404 => 'Spreadsheet tidak ditemukan. Periksa link-nya.',
            $response->tooManyRequests() => 'Batas permintaan Google Sheets tercapai. Dicoba lagi otomatis.',
            default => 'Google Sheets menolak pembaruan. HTTP '.$response->status(),
        }, retryable: $response->serverError() || $response->tooManyRequests());
    }

    /**
     * @return array<string, mixed>
     */
    private function credentials(): array
    {
        $path = config('services.google_sheets.credentials');

        return is_string($path) && is_file($path) && is_readable($path)
            ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function encode(array $data): string
    {
        return $this->base64Url(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
