<?php
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\IOFactory;

final class MemberImportService
{
    private const HEADERS = [
        'รหัสสมาชิก',
        'ชื่อสมาชิก',
        'เบอร์โทร',
        'แต้มยกมา',
        'ยอดขายตามบิล',
        'ยอดคิดแต้ม',
        'แต้มงวดนี้',
        'แต้มใช้ไป',
        'แต้มคงเหลือ',
    ];

    public function parse(string $path, string $extension): array
    {
        $rows = in_array($extension, ['xls', 'xlsx'], true)
            ? $this->readSpreadsheet($path)
            : $this->readDelimitedFile($path);

        if ($rows === []) {
            return ['rows' => [], 'skipped' => 0, 'errors' => ['ไฟล์ไม่มีข้อมูล']];
        }

        $headers = array_map(fn ($header) => trim((string) $header), array_shift($rows));
        if (isset($headers[0])) {
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
        }
        if ($headers !== self::HEADERS) {
            return [
                'rows' => [],
                'skipped' => 0,
                'errors' => ['หัวตารางต้องตรงตามรูปแบบที่กำหนด: ' . implode(' | ', self::HEADERS)],
            ];
        }

        $normalized = [];
        $errors = [];
        $seenMemberCodes = [];
        $skipped = 0;

        foreach ($rows as $offset => $cells) {
            $lineNumber = $offset + 2;
            $cells = array_pad(array_slice(array_values($cells), 0, count(self::HEADERS)), count(self::HEADERS), null);
            if (count(array_filter($cells, static fn ($value) => trim((string) $value) !== '')) === 0) {
                $skipped++;
                continue;
            }

            try {
                $memberCode = trim((string) $cells[0]);
                $fullName = trim((string) $cells[1]);
                $phone = trim((string) $cells[2]);
                if ($memberCode === '' || strlen($memberCode) > 32) {
                    throw new InvalidArgumentException('รหัสสมาชิกต้องมีค่าและยาวไม่เกิน 32 ตัวอักษร');
                }
                if ($fullName === '' || mb_strlen($fullName, 'UTF-8') > 200) {
                    throw new InvalidArgumentException('ชื่อสมาชิกต้องมีค่าและยาวไม่เกิน 200 ตัวอักษร');
                }
                if ($phone === '' || strlen($phone) > 24) {
                    throw new InvalidArgumentException('เบอร์โทรต้องมีค่าและยาวไม่เกิน 24 ตัวอักษร');
                }
                if (isset($seenMemberCodes[$memberCode])) {
                    throw new InvalidArgumentException('มีรหัสสมาชิกซ้ำในไฟล์');
                }
                $seenMemberCodes[$memberCode] = true;

                $numeric = [];
                foreach (array_slice($cells, 3) as $column => $value) {
                    $numeric[] = $this->parseNumber($value, self::HEADERS[$column + 3]);
                }

                $normalized[] = [
                    'member_code' => $memberCode,
                    'full_name' => $fullName,
                    'phone' => $phone,
                    'carry_forward_points' => $numeric[0],
                    'total_sales' => $numeric[1],
                    'qualifying_sales' => $numeric[2],
                    'period_points' => $numeric[3],
                    'pos_points_spent' => $numeric[4],
                    'points_balance' => $numeric[5],
                ];
            } catch (InvalidArgumentException $exception) {
                $errors[] = "แถว {$lineNumber}: {$exception->getMessage()}";
                if (count($errors) >= 100) {
                    $errors[] = 'แสดงข้อผิดพลาดสูงสุด 100 รายการ';
                    break;
                }
            }
        }

        return ['rows' => $normalized, 'skipped' => $skipped, 'errors' => $errors];
    }

    private function readSpreadsheet(string $path): array
    {
        require_once dirname(__DIR__) . '/vendor/autoload.php';
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(false);
        $spreadsheet = $reader->load($path);
        try {
            return $spreadsheet->getActiveSheet()->toArray(null, true, false, false);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function readDelimitedFile(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('ไม่สามารถอ่านไฟล์นำเข้าได้');
        }

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                return [];
            }
            $delimiters = [',' => substr_count($firstLine, ','), "\t" => substr_count($firstLine, "\t"), ';' => substr_count($firstLine, ';')];
            arsort($delimiters);
            $delimiter = (string) array_key_first($delimiters);
            rewind($handle);

            $rows = [];
            while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
                $rows[] = $row;
            }
            return $rows;
        } finally {
            fclose($handle);
        }
    }

    private function parseNumber(mixed $value, string $column): float
    {
        $text = trim((string) $value);
        if ($text === '' || strcasecmp($text, '<Default Format>') === 0) {
            return 0.0;
        }

        $normalized = str_replace([',', ' ', "\u{00A0}"], '', $text);
        $maximum = in_array($column, ['ยอดขายตามบิล', 'ยอดคิดแต้ม'], true)
            ? 999999999999.99
            : 9999999999.99;
        if (!is_numeric($normalized) || (float) $normalized < 0 || (float) $normalized > $maximum) {
            throw new InvalidArgumentException("คอลัมน์ {$column} มีค่าเกินขอบเขตตัวเลขที่ระบบรองรับ");
        }

        return (float) $normalized;
    }
}
