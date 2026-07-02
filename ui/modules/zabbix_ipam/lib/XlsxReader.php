<?php
/**
 * 纯 PHP XLSX 文件读取器 — 零外部依赖
 *
 * 使用 PHP 内置的 gzinflate（ZIP 解压）和 SimpleXML（XML 解析）
 * 来读取 .xlsx 文件。无需 ZipArchive 扩展或任何第三方库。
 */

namespace Modules\ZabbixIpam\Lib;

class XlsxReader {

    /**
     * 读取 XLSX 文件的第一个工作表
     * @param  string $filePath XLSX 文件路径
     * @return array[] 行数组，每行为列值数组，第一行是表头
     * @throws \RuntimeException 解析失败时抛出
     */
    public static function read(string $filePath): array {
        $data = file_get_contents($filePath);
        if ($data === false || strlen($data) < 4) {
            throw new \RuntimeException('Cannot read file');
        }

        $files = self::parseZip($data);
        if (empty($files)) {
            throw new \RuntimeException('Invalid file format');
        }

        $sharedStrings = [];
        if (isset($files['xl/sharedStrings.xml'])) {
            $ssXml = $files['xl/sharedStrings.xml'];
            libxml_use_internal_errors(true);
            $ss = simplexml_load_string($ssXml);
            if ($ss) {
                foreach ($ss->si as $si) {
                    $t = '';
                    if (isset($si->r)) {
                        foreach ($si->r as $r) $t .= (string)($r->t ?? '');
                    } elseif (isset($si->t)) {
                        $t = (string)$si->t;
                    }
                    $sharedStrings[] = $t;
                }
            }
            libxml_clear_errors();
        }

        $sheetPath = 'xl/worksheets/sheet1.xml';
        $sheetXml = $files[$sheetPath] ?? null;
        if ($sheetXml === null) {
            for ($i = 1; $i <= 10; $i++) {
                $path = "xl/worksheets/sheet{$i}.xml";
                if (isset($files[$path])) { $sheetXml = $files[$path]; break; }
            }
        }
        if ($sheetXml === null) {
            throw new \RuntimeException('No sheet found');
        }

        libxml_use_internal_errors(true);
        $sheet = simplexml_load_string($sheetXml);
        if ($sheet === false) {
            throw new \RuntimeException('Invalid sheet XML');
        }

        $rows = [];
        foreach ($sheet->sheetData->row as $row) {
            $rowData = [];
            $colIndex = 0;

            foreach ($row->c as $cell) {
                $attrs = $cell->attributes();
                $ref   = (string)$attrs['r'];

                preg_match('/^([A-Z]+)/', $ref, $m);
                $targetIndex = self::colLetterToIndex($m[1] ?? 'A');

                while ($colIndex < $targetIndex) { $rowData[] = ''; $colIndex++; }

                $type  = (string)($attrs['t'] ?? '');
                $value = (string)($cell->v ?? '');

                if ($type === 's' && $value !== '') {
                    $value = $sharedStrings[(int)$value] ?? '';
                } elseif ($type === 'inlineStr') {
                    $value = (string)($cell->is->t ?? '');
                }

                $rowData[] = $value;
                $colIndex++;
            }
            $rows[] = $rowData;
        }
        libxml_clear_errors();

        while (!empty($rows) && self::isEmptyRow(end($rows))) array_pop($rows);

        return $rows;
    }

    private static function parseZip(string $data): array {
        $files = [];

        $eocdPos = strrpos($data, "PK\x05\x06");
        if ($eocdPos === false) return $files;

        $eocd = substr($data, $eocdPos + 12, 8);
        if (strlen($eocd) < 8) return $files;
        $cdOffset     = self::readUint32($eocd, 4);
        $totalEntries = self::readUint16($eocd, 0);

        $pos = $cdOffset;
        for ($i = 0; $i < $totalEntries; $i++) {
            if (substr($data, $pos, 4) !== "PK\x01\x02") break;

            $fileNameLen = self::readUint16($data, $pos + 28);
            $extraLen    = self::readUint16($data, $pos + 30);
            $commentLen  = self::readUint16($data, $pos + 32);
            $localOffset = self::readUint32($data, $pos + 42);
            $compSize    = self::readUint32($data, $pos + 20);
            $method      = self::readUint16($data, $pos + 10);

            $name = substr($data, $pos + 46, $fileNameLen);
            $pos += 46 + $fileNameLen + $extraLen + $commentLen;

            if (substr($data, $localOffset, 4) !== "PK\x03\x04") continue;

            $localNameLen  = self::readUint16($data, $localOffset + 26);
            $localExtraLen = self::readUint16($data, $localOffset + 28);
            $contentStart  = $localOffset + 30 + $localNameLen + $localExtraLen;

            $content = substr($data, $contentStart, $compSize);

            if ($method === 8) {
                $content = @gzinflate($content);
                if ($content === false) continue;
            } elseif ($method !== 0) {
                continue;
            }

            $files[$name] = $content;
        }

        return $files;
    }

    private static function readUint16(string $data, int $offset): int {
        return unpack('v', substr($data, $offset, 2))[1];
    }

    private static function readUint32(string $data, int $offset): int {
        return unpack('V', substr($data, $offset, 4))[1];
    }

    private static function colLetterToIndex(string $letters): int {
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }
        return $index - 1;
    }

    private static function isEmptyRow(array $row): bool {
        foreach ($row as $v) { if (trim((string)$v) !== '') return false; }
        return true;
    }
}
