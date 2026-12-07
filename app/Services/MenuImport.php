<?php

namespace App\Services;

use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\ServingOption;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use ZipArchive;

class MenuImport
{
    private const HEADERS = [
        'name_en', 'name_km', 'category', 'category_km', 'category_type',
        'price', 'price_s', 'price_l', 'served', 'active',
    ];

    public function import(string $path): int
    {
        $rows = $this->readItems($path);

        try {
            return Cache::lock('shop:menu-import', 120)->block(5, fn () => DB::transaction(function () use ($rows) {
                foreach ($rows as $number => $row) {
                    $this->saveRow($number, $row);
                }

                return count($rows);
            }, 3));
        } catch (LockTimeoutException) {
            $this->invalid('Another import is running. Please try again.');
        }
    }

    private function readItems(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            $this->invalid('Choose a readable Excel .xlsx file.');
        }

        try {
            $uncompressedBytes = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $uncompressedBytes += $zip->statIndex($index)['size'];
                if ($uncompressedBytes > 24 * 1024 * 1024 || $zip->numFiles > 200) {
                    $this->invalid('This workbook is too large. Copy the Items sheet into a fresh copy of the sample.');
                }
            }
        } finally {
            $zip->close();
        }

        $reader = new Xlsx;
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly('Items');
        $reader->setReadEmptyCells(false);
        try {
            $info = collect($reader->listWorksheetInfo($path))->firstWhere('worksheetName', 'Items');
            if (!$info || $info['totalRows'] > 501 || $info['totalColumns'] > count(self::HEADERS)) {
                $this->invalid('Use the Items sheet and columns from the sample, with up to 500 item rows.');
            }
            $book = $reader->load($path);
        } catch (SpreadsheetException) {
            $this->invalid('Choose a readable Excel .xlsx file.');
        }

        try {
            $sheet = $book->getSheetByName('Items');
            if ($sheet->rangeToArray('A1:J1', null, false, false)[0] !== self::HEADERS) {
                $this->invalid('Copy the column headings from row 1 of the sample.');
            }

            $rows = [];
            for ($number = 2; $number <= $sheet->getHighestDataRow(); $number++) {
                $row = [];
                foreach (self::HEADERS as $index => $header) {
                    $cell = $sheet->getCell([$index + 1, $number]);
                    if ($cell->getDataType() === DataType::TYPE_FORMULA) {
                        $this->invalid("Row {$number}: paste values in place of formulas.");
                    }
                    $raw = $cell->getValue();
                    $value = is_bool($raw) ? ($raw ? 'yes' : 'no') : trim((string) $raw);
                    $row[$header] = $value === '' ? null : $value;
                }
                if (array_filter($row, fn ($value) => $value !== null)) {
                    $rows[$number] = $row;
                }
            }
            if ($rows === []) {
                $this->invalid('Add at least one item below the column headings.');
            }

            return $rows;
        } finally {
            $book->disconnectWorksheets();
        }
    }

    private function saveRow(int $number, array $row): void
    {
        $row['category_type'] = Str::lower($row['category_type'] ?? '');
        $row['active'] = Str::lower($row['active'] ?? 'yes');
        $drink = $row['category_type'] === 'drink';
        $validator = Validator::make($row, [
            'name_en' => 'required|string|max:100',
            'name_km' => 'required|string|max:100',
            'category' => 'required|string|max:100',
            'category_km' => 'nullable|string|max:100',
            'category_type' => 'required|in:standard,drink',
            'price' => ['required', MenuItem::PRICE_RULE],
            'price_s' => $drink ? ['required', MenuItem::PRICE_RULE] : ['prohibited'],
            'price_l' => $drink ? ['required', MenuItem::PRICE_RULE] : ['prohibited'],
            'served' => $drink ? ['required', 'max:100'] : ['prohibited'],
            'active' => ['required', Rule::in(['yes', 'no', '1', '0', 'true', 'false'])],
        ], [
            'regex' => 'Enter a USD amount with up to two decimal places in :attribute.',
            'prohibited' => 'Leave :attribute blank for standard items.',
        ], ['price' => 'price', 'price_s' => 'S price', 'price_l' => 'L price']);
        if ($validator->fails()) {
            $this->invalid("Row {$number}: ".$validator->errors()->first());
        }

        $categorySlug = Str::slug($row['category'], '-', null, []);
        if ($categorySlug === '') {
            $this->invalid("Row {$number}: use an English category name with letters or numbers.");
        }
        $category = MenuCategory::firstOrCreate(['slug' => $categorySlug], [
            'name_en' => $row['category'],
            'name_km' => $row['category_km'] ?? $row['category'],
            'is_drink' => $drink,
        ]);
        if ($category->is_drink !== $drink) {
            $this->invalid("Row {$number}: category {$category->name_en} already uses the ".($category->is_drink ? 'drink' : 'standard').' type.');
        }

        $served = $drink ? Str::slug($row['served'], '-', null, []) : null;
        if ($drink && !ServingOption::where('slug', $served)->exists()) {
            $this->invalid("Row {$number}: choose a serving option listed on the import page.");
        }
        if (MenuItem::where('category', $categorySlug)->whereRaw('LOWER(name_en) = ?', [Str::lower($row['name_en'])])->exists()) {
            $this->invalid("Row {$number}: {$row['name_en']} already exists in {$category->name_en}.");
        }

        MenuItem::create([
            'name_en' => $row['name_en'],
            'name_km' => $row['name_km'],
            'category' => $categorySlug,
            'temperature' => $served,
            'price_cents' => MenuItem::priceToCents($row['price']),
            'small_price_cents' => $drink ? MenuItem::priceToCents($row['price_s']) : null,
            'large_price_cents' => $drink ? MenuItem::priceToCents($row['price_l']) : null,
            'active' => in_array($row['active'], ['yes', '1', 'true'], true),
        ]);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['workbook' => $message]);
    }
}
