<?php

namespace App\Modules\Tenant\Services;

use App\Modules\Tenant\Models\DocumentSequence;
use Illuminate\Support\Facades\DB;

class SequenceGeneratorService
{
    /**
     * Generate the next sequential document number safely inside a DB transaction.
     */
    public function nextNumber(
        int $tenantId,
        int $companyId,
        string $documentType,
        string $defaultPrefix,
        ?int $branchId = null,
    ): string {
        $fiscalYear = $this->currentFiscalYear();

        return DB::transaction(function () use (
            $tenantId,
            $companyId,
            $branchId,
            $documentType,
            $defaultPrefix,
            $fiscalYear,
        ): string {
            $sequence = DocumentSequence::query()
                ->where('tenant_id', $tenantId)
                ->where('company_id', $companyId)
                ->where('document_type', $documentType)
                ->where('fiscal_year', $fiscalYear)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = DocumentSequence::create([
                    'tenant_id' => $tenantId,
                    'company_id' => $companyId,
                    'branch_id' => $branchId,
                    'document_type' => $documentType,
                    'prefix' => $defaultPrefix,
                    'next_number' => 1,
                    'padding' => 5,
                    'fiscal_year' => $fiscalYear,
                ]);
            }

            $number = $sequence->next_number;
            $sequence->increment('next_number');

            $padded = str_pad((string) $number, $sequence->padding, '0', STR_PAD_LEFT);

            return "{$sequence->prefix}-{$fiscalYear}-{$padded}";
        });
    }

    public function currentFiscalYear(): string
    {
        $now = now();
        $year = (int) $now->format('Y');
        $month = (int) $now->format('n');

        return $month >= 4
            ? sprintf('%d-%02d', $year, ($year + 1) % 100)
            : sprintf('%d-%02d', $year - 1, $year % 100);
    }
}
