<?php

namespace App\Modules\Product\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Modules\Product\Models\Manufacturer;
use App\Modules\Tenant\Services\OrgContextManager;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImportExportController extends Controller
{
    /**
     * @var list<string>
     */
    protected const HEADERS = [
        'name',
        'generic_name',
        'sku',
        'product_code',
        'barcode',
        'category',
        'brand',
        'manufacturer',
        'hsn_code',
        'gst_rate',
        'dosage_form',
        'pack_size',
        'base_unit',
        'strength',
        'prescription_type',
        'product_classification',
        'price',
        'min_stock',
        'reorder_level',
        'status',
    ];

    public function downloadTemplate(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            // UTF-8 BOM for clean Excel compatibility
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::HEADERS);
            fputcsv($out, [
                'Paracetamol 500mg Strip',
                'Paracetamol',
                'PARA-500-STR',
                'P0001',
                '8901234567890',
                'Tablets',
                'Calpol',
                'GSK Pharma',
                '30049099',
                '12.00',
                'Tablet',
                '10 Tablets',
                'Tablet',
                '500mg',
                'OTC',
                'commercial',
                '24.50',
                '100',
                '250',
                'active',
            ]);
            fclose($out);
        }, 'pharma_products_import_template.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = Product::query()
            ->with(['category:id,name', 'brand:id,name', 'manufacturer:id,name'])
            ->orderBy('id');

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('generic_name', 'like', "%{$search}%");
            });
        }

        if ($request->filled('product_classification')) {
            $query->where('product_classification', $request->query('product_classification'));
        }

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::HEADERS);

            $query->chunkById(500, function ($products) use ($out): void {
                foreach ($products as $p) {
                    fputcsv($out, [
                        $p->name,
                        $p->generic_name,
                        $p->sku,
                        $p->product_code,
                        $p->barcode,
                        $p->category?->name,
                        $p->brand?->name,
                        $p->manufacturer?->name,
                        $p->hsn_code,
                        $p->gst_rate,
                        $p->dosage_form,
                        $p->pack_size,
                        $p->base_unit,
                        $p->strength,
                        $p->prescription_type,
                        $p->product_classification,
                        $p->price,
                        $p->min_stock,
                        $p->reorder_level,
                        $p->status,
                    ]);
                }
            });

            fclose($out);
        }, 'products_export_'.now()->format('Ymd_His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Supports dry_run=1 for validation preview and dry_run=0 for transactional import.
     */
    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
            'dry_run' => ['sometimes', 'boolean'],
        ]);

        $tenantId = app(TenantManager::class)->getTenantId();
        $companyId = app(OrgContextManager::class)->getCompanyId();
        $dryRun = $request->boolean('dry_run', false);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        if ($handle === false) {
            return response()->json(['success' => false, 'message' => 'Unable to read uploaded file.'], 422);
        }

        $headerLine = fgetcsv($handle);
        if (! is_array($headerLine)) {
            fclose($handle);

            return response()->json(['success' => false, 'message' => 'Import file is empty.'], 422);
        }

        $headers = array_map(fn ($h) => strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $h))), $headerLine);

        $validRows = [];
        $errors = [];
        $seenSkus = [];
        $rowNum = 1;

        $existingSkus = Product::query()
            ->where('tenant_id', $tenantId)
            ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
            ->whereNotNull('sku')
            ->pluck('sku')
            ->map(fn ($s) => strtolower((string) $s))
            ->flip()
            ->all();

        while (($row = fgetcsv($handle)) !== false) {
            $rowNum++;
            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $assoc = [];
            foreach ($headers as $idx => $col) {
                $assoc[$col] = isset($row[$idx]) ? trim((string) $row[$idx]) : null;
            }

            $rowErrors = [];
            if (empty($assoc['name'])) {
                $rowErrors[] = 'Product name is required.';
            }

            $sku = $assoc['sku'] ?? null;
            if (! empty($sku)) {
                $skuLower = strtolower($sku);
                if (isset($seenSkus[$skuLower])) {
                    $rowErrors[] = "Duplicate SKU '{$sku}' inside uploaded file.";
                } elseif (isset($existingSkus[$skuLower])) {
                    $rowErrors[] = "SKU '{$sku}' already exists for this tenant/company.";
                }
                $seenSkus[$skuLower] = true;
            }

            $price = $assoc['price'] ?? '0';
            if (! is_numeric($price) || (float) $price < 0) {
                $rowErrors[] = 'Price must be a non-negative number.';
            }

            $gstRate = $assoc['gst_rate'] ?? '12';
            if ($gstRate !== '' && (! is_numeric($gstRate) || (float) $gstRate < 0 || (float) $gstRate > 100)) {
                $rowErrors[] = 'GST rate must be between 0 and 100.';
            }

            $classification = $assoc['product_classification'] ?: 'commercial';
            if (! in_array($classification, ['commercial', 'sample_pack', 'promotional_gift'], true)) {
                $rowErrors[] = "Invalid product_classification '{$classification}'.";
            }

            if (! empty($rowErrors)) {
                $errors[] = [
                    'row' => $rowNum,
                    'sku' => $sku,
                    'name' => $assoc['name'] ?? '',
                    'errors' => $rowErrors,
                ];

                continue;
            }

            $validRows[] = $assoc;
        }

        fclose($handle);

        $importedCount = 0;
        if (! $dryRun && count($validRows) > 0) {
            DB::transaction(function () use ($validRows, $tenantId, $companyId, &$importedCount): void {
                foreach ($validRows as $r) {
                    $categoryId = ! empty($r['category'])
                        ? Category::firstOrCreate(['tenant_id' => $tenantId, 'name' => $r['category']], ['status' => 'active'])->id
                        : null;
                    $brandId = ! empty($r['brand'])
                        ? Brand::firstOrCreate(['tenant_id' => $tenantId, 'name' => $r['brand']], ['status' => 'active'])->id
                        : null;
                    $manufacturerId = ! empty($r['manufacturer'])
                        ? Manufacturer::firstOrCreate(['tenant_id' => $tenantId, 'name' => $r['manufacturer']], ['is_active' => true])->id
                        : null;

                    $classification = $r['product_classification'] ?: 'commercial';

                    Product::create([
                        'tenant_id' => $tenantId,
                        'company_id' => $companyId,
                        'category_id' => $categoryId,
                        'brand_id' => $brandId,
                        'manufacturer_id' => $manufacturerId,
                        'name' => $r['name'],
                        'generic_name' => $r['generic_name'] ?: null,
                        'sku' => $r['sku'] ?: null,
                        'product_code' => $r['product_code'] ?: null,
                        'barcode' => $r['barcode'] ?: null,
                        'hsn_code' => $r['hsn_code'] ?: null,
                        'gst_rate' => $r['gst_rate'] !== '' && $r['gst_rate'] !== null ? (float) $r['gst_rate'] : 12.00,
                        'dosage_form' => $r['dosage_form'] ?: null,
                        'pack_size' => $r['pack_size'] ?: null,
                        'base_unit' => $r['base_unit'] ?: 'Unit',
                        'strength' => $r['strength'] ?: null,
                        'prescription_type' => $r['prescription_type'] ?: 'OTC',
                        'product_classification' => $classification,
                        'is_not_for_sale' => $classification === 'sample_pack',
                        'price' => (float) ($r['price'] ?? 0),
                        'min_stock' => (float) ($r['min_stock'] ?? 0),
                        'reorder_level' => (float) ($r['reorder_level'] ?? 0),
                        'status' => in_array($r['status'] ?? '', ['active', 'inactive', 'draft', 'archived'], true) ? $r['status'] : 'active',
                    ]);
                    $importedCount++;
                }
            });
        }

        return response()->json([
            'success' => true,
            'message' => $dryRun
                ? 'Dry-run validation completed.'
                : "Imported {$importedCount} product(s) successfully.",
            'data' => [
                'dry_run' => $dryRun,
                'total_rows' => count($validRows) + count($errors),
                'valid_count' => count($validRows),
                'error_count' => count($errors),
                'imported_count' => $importedCount,
                'errors' => $errors,
            ],
        ]);
    }
}
