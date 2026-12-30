<?php

namespace Modules\Warehouse\App\Services;

use Modules\Warehouse\Entities\WarehouseItem;
use Modules\Warehouse\Entities\WarehouseIssueDocument;
use Modules\Warehouse\Entities\WarehousePurchaseReceipt;
use Modules\Warehouse\Entities\WarehouseTransferRequest;

class WarehouseCodeService
{
    /**
     * Generate unique transfer request number (e.g. WH-TRN-100001)
     */
    public function generateTransferRequestCode(string $prefix = 'WH-TRN-'): string
    {
        return $this->generateSequentialTransferCode('transfer_number', $prefix);
    }

    /**
     * Generate unique system request number (e.g. WH-REQ-100001)
     */
    public function generateRequestNumber(string $prefix = 'WH-REQ-'): string
    {
        return $this->generateSequentialTransferCode('request_number', $prefix);
    }

    protected function generateSequentialTransferCode(string $column, string $prefix): string
    {
        $latest = WarehouseTransferRequest::withTrashed()
            ->where($column, 'like', "{$prefix}%")
            ->orderBy('id', 'desc')
            ->first();

        $counter = 100001;
        if ($latest && preg_match('/(\d+)$/', (string)$latest->{$column}, $matches)) {
            $counter = max($counter, (int)$matches[1] + 1);
        }

        $code = $prefix . $counter;
        while (WarehouseTransferRequest::withTrashed()->where($column, $code)->exists()) {
            $counter++;
            $code = $prefix . $counter;
        }

        return $code;
    }

    /**
     * Generate unique goods issue / consumption document number (e.g. WH-OUT-100001)
     */
    public function generateIssueNumber(string $prefix = 'WH-OUT-'): string
    {
        $latest = WarehouseIssueDocument::withTrashed()
            ->where('issue_number', 'like', "{$prefix}%")
            ->orderBy('id', 'desc')
            ->first();

        $counter = 100001;
        if ($latest && preg_match('/(\d+)$/', (string)$latest->issue_number, $matches)) {
            $counter = max($counter, (int)$matches[1] + 1);
        }

        $code = $prefix . $counter;
        while (WarehouseIssueDocument::withTrashed()->where('issue_number', $code)->exists()) {
            $counter++;
            $code = $prefix . $counter;
        }

        return $code;
    }

    /**
     * Generate unique purchase receipt number (e.g. WH-PUR-100001)
     */
    public function generatePurchaseReceiptCode(string $prefix = 'WH-PUR-'): string
    {
        $latest = WarehousePurchaseReceipt::withTrashed()
            ->where('receipt_number', 'like', "{$prefix}%")
            ->orderBy('id', 'desc')
            ->first();

        $counter = 100001;
        if ($latest && preg_match('/(\d+)$/', $latest->receipt_number, $matches)) {
            $counter = max($counter, (int)$matches[1] + 1);
        }

        $code = $prefix . $counter;
        while (WarehousePurchaseReceipt::withTrashed()->where('receipt_number', $code)->exists()) {
            $counter++;
            $code = $prefix . $counter;
        }

        return $code;
    }

    /**
     * Generate unique system code for item (e.g. WH-INV-100001)
     */
    public function generateSystemCode(string $prefix = 'WH-INV-'): string
    {
        $latest = WarehouseItem::withTrashed()
            ->where('system_code', 'like', "{$prefix}%")
            ->orderBy('id', 'desc')
            ->first();

        $counter = 100001;
        if ($latest && preg_match('/(\d+)$/', (string)$latest->system_code, $matches)) {
            $counter = max($counter, (int)$matches[1] + 1);
        }

        $code = $prefix . $counter;
        while (WarehouseItem::withTrashed()->where('system_code', $code)->exists()) {
            $counter++;
            $code = $prefix . $counter;
        }

        return $code;
    }

    /**
     * Normalize Persian/Arabic characters, zero-width spaces, and trim.
     */
    public function normalizePersianText(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        $normalized = str_replace(
            ['ي', 'ك', "\u{200C}", "\u{00A0}", '‌'],
            ['ی', 'ک', ' ', ' ', ' '],
            $text
        );

        return trim((string)preg_replace('/\s+/u', ' ', $normalized));
    }

    /**
     * Extract clean display label and short ASCII code from values like:
     * - "جراحی فک و صورت(IMP)" -> ['name' => 'جراحی فک و صورت', 'code' => 'IMP']
     * - "(R152)15-2%"           -> ['name' => '15-2%', 'code' => 'R152']
     * - "واش افزایشی مدیوم(رگولار)بادی(WM)" -> ['name' => 'واش افزایشی مدیوم(رگولار)بادی', 'code' => 'WM']
     * - "RS PRO" / "SIC"        -> ['name' => 'RS PRO', 'code' => 'RSPRO']
     * - "کاور یونیت"            -> ['name' => 'کاور یونیت', 'code' => null]
     * - "-"                     -> ['name' => null, 'code' => null]
     *
     * @return array{name: ?string, code: ?string}
     */
    public function extractLabelAndCode(?string $raw): array
    {
        $clean = $this->normalizePersianText($raw);

        if ($clean === '' || in_array($clean, ['-', '--', '---', 'ندارد', 'خالی'], true)) {
            return ['name' => null, 'code' => null];
        }

        $name = $clean;
        $code = null;

        // 1. Trailing ASCII code in parentheses: e.g. "جراحی فک و صورت(IMP)" or "روکش موقت(T M)"
        if (preg_match('/^(.*?)\(([^()]+)\)\s*$/u', $clean, $m)) {
            $candidatePrefix = trim($m[1]);
            $candidateCode = trim($m[2]);
            if ($candidatePrefix !== '' && preg_match('/^[A-Za-z0-9_\-\s\.\/]+$/', $candidateCode)) {
                $name = $candidatePrefix;
                $code = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $candidateCode));
            }
        }
        // 2. Leading ASCII code in parentheses: e.g. "(R152)15-2%"
        elseif (preg_match('/^\(([^()]+)\)\s*(.+)$/u', $clean, $m)) {
            $candidateCode = trim($m[1]);
            $candidateSuffix = trim($m[2]);
            if ($candidateSuffix !== '' && preg_match('/^[A-Za-z0-9_\-\s\.\/]+$/', $candidateCode)) {
                $name = $candidateSuffix;
                $code = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $candidateCode));
            }
        }

        // 3. Fallback for pure ASCII labels without parentheses (e.g. "RS PRO", "SIC", "BWELL")
        if ($code === null && preg_match('/^[A-Za-z0-9_\-\s\.\/]+$/', $name)) {
            $asciiCode = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $name));
            if ($asciiCode !== '' && strlen($asciiCode) <= 20) {
                $code = $asciiCode;
            }
        }

        if ($code === '') {
            $code = null;
        }

        return [
            'name' => $name !== '' ? $name : null,
            'code' => $code,
        ];
    }

    /**
     * Convert Persian/Arabic digits to Western ASCII digits.
     */
    public function normalizeDigits(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        return strtr($text, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    /**
     * Replace decimal commas/separators strictly between digits (e.g. "5,5x10" -> "5.5x10", "۵،۵" -> "۵.۵").
     */
    public function normalizeDecimalCommas(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        return (string)preg_replace('/(?<=[0-9۰-۹٠-٩])[,،٫](?=[0-9۰-۹٠-٩])/u', '.', $text);
    }

    /**
     * Normalize dimension/size/color spec:
     * - Trims & normalizes Persian/Arabic characters
     * - Converts Persian/Arabic digits to ASCII digits
     * - Converts decimal commas between digits to dot: "5,5x10" / "۵،۵x۱۰" -> "5.5x10"
     * - Treats '-', '--', '---', 'ندارد' as null
     * - Collapses spaces around 'x' / '×' between numbers: "4.1 x 11.5" -> "4.1x11.5"
     */
    public function normalizeSpec(?string $spec): ?string
    {
        $clean = $this->normalizePersianText($spec);
        if ($clean === '' || in_array($clean, ['-', '--', '---', 'ندارد', 'خالی'], true)) {
            return null;
        }

        $clean = $this->normalizeDecimalCommas($this->normalizeDigits($clean));
        $clean = (string)preg_replace('/(?<=\d)\s*[xX×]\s*(?=\d)/u', 'x', $clean);
        return trim($clean);
    }

    /**
     * Compose suggested SKU/commercial code based on formula:
     * شناسه اختصاری دسته + "-" + "شناسه اختصاری زیردسته" + "-" + "شناسه اختصاری جنس" + "-" + "شناسه اختصاری برند" + "-" + سایز
     */
    public function generateSuggestedSku(
        ?string $categoryCode = null,
        ?string $subcategoryCode = null,
        ?string $itemTypeCode = null,
        ?string $brandCode = null,
        ?string $spec = null
    ): string {
        $parts = [];

        foreach ([$categoryCode, $subcategoryCode, $itemTypeCode, $brandCode] as $segment) {
            $seg = trim((string)$segment);
            if ($seg !== '' && $seg !== '-') {
                $parts[] = strtoupper((string)preg_replace('/\s+/', '', $seg));
            }
        }

        $specClean = $this->normalizeSpec($spec);
        if ($specClean !== null) {
            $cleanSpec = trim((string)preg_replace('/\s+/', '-', $specClean));
            $parts[] = $cleanSpec;
        }

        return strtoupper(implode('-', array_filter($parts)));
    }

    /**
     * Ensure a SKU/commercial code is unique across all items (including soft-deleted),
     * appending a sequential numeric suffix (-2, -3, ...) when the base code is already taken.
     */
    public function ensureUniqueSku(string $baseCode, ?int $ignoreItemId = null): string
    {
        $base = trim($baseCode);
        if ($base === '') {
            return $this->generateSystemCode();
        }

        $exists = function (string $candidate) use ($ignoreItemId): bool {
            return WarehouseItem::withTrashed()
                ->where('code', $candidate)
                ->when($ignoreItemId, fn($q) => $q->where('id', '!=', $ignoreItemId))
                ->exists();
        };

        if (!$exists($base)) {
            return $base;
        }

        $counter = 2;
        $maxBaseLen = 90;
        $truncatedBase = mb_substr($base, 0, $maxBaseLen);
        while ($exists($truncatedBase . '-' . $counter)) {
            $counter++;
        }

        return $truncatedBase . '-' . $counter;
    }

    /**
     * Compose suggested Persian product name based on formula:
     * "عنوان  زیردسته" + "عنوان  جنس" + "عنوان برند" + سایز
     */
    public function generateSuggestedName(
        ?string $subcategory = null,
        ?string $itemType = null,
        ?string $brand = null,
        ?string $spec = null
    ): string {
        $parts = [];

        foreach ([$subcategory, $itemType, $brand] as $rawPart) {
            $parsed = $this->extractLabelAndCode($rawPart);
            if (!empty($parsed['name'])) {
                $parts[] = $parsed['name'];
            }
        }

        $specClean = $this->normalizeSpec($spec);
        if ($specClean !== null) {
            $parts[] = $specClean;
        }

        return implode(' ', array_filter($parts));
    }
}
