<?php
/**
 * 纯 PHP XLSX 文件读取器 — 零外部依赖
 *
 * 使用 PHP 内置的 gzinflate（ZIP 解压）和 SimpleXML（XML 解析）
 * 来读取 .xlsx 文件。无需 ZipArchive 扩展或任何第三方库。
 *
 * 原理：XLSX 是一个 ZIP 压缩包，包含 XML 工作表文件。
 * 第一步：手动解析 ZIP 结构找到 xl/sharedStrings.xml 和 xl/worksheets/sheet1.xml
 * 第二步：用 gzinflate 解压 DEFLATE 压缩的文件内容
 * 第三步：用 SimpleXML 解析 XML，提取单元格数据和共享字符串
 */

namespace Modules\ZabbixLedger\Lib;

class XlsxReader {

    /**
     * 读取 XLSX 文件的第一个工作表
     * @param  string $filePath XLSX 文件路径
     * @return array[] 行数组，每行为列值数组，第一行是表头
     * @throws \RuntimeException 解析失败时抛出
     */
    public static function read(string $filePath): array {
        // 读取整个文件到内存
        $data = file_get_contents($filePath);
        if ($data === false || strlen($data) < 4) {
            throw new \RuntimeException('Cannot read file');
        }

        // 解析 ZIP 结构，提取所有文件内容
        $files = self::parseZip($data);
        if (empty($files)) {
            throw new \RuntimeException('Invalid file format');
        }

        // ── 解析共享字符串表 ──
        $sharedStrings = [];
        if (isset($files['xl/sharedStrings.xml'])) {
            $ssXml = $files['xl/sharedStrings.xml'];                 // 获取 XML 内容
            libxml_use_internal_errors(true);                        // 抑制 XML 警告
            $ss = simplexml_load_string($ssXml);                     // 解析 XML
            if ($ss) {
                foreach ($ss->si as $si) {                          // 遍历每个字符串项
                    $t = '';
                    if (isset($si->r)) {                            // 富文本格式
                        foreach ($si->r as $r) $t .= (string)($r->t ?? '');
                    } elseif (isset($si->t)) {                      // 纯文本格式
                        $t = (string)$si->t;
                    }
                    $sharedStrings[] = $t;                          // 存入索引数组
                }
            }
            libxml_clear_errors();
        }

        // ── 查找并解析第一个工作表 ──
        $sheetPath = 'xl/worksheets/sheet1.xml';                     // 默认第一个工作表
        $sheetXml = $files[$sheetPath] ?? null;
        if ($sheetXml === null) {
            // 如果 sheet1 不存在，依次尝试 sheet2~sheet10
            for ($i = 1; $i <= 10; $i++) {
                $path = "xl/worksheets/sheet{$i}.xml";
                if (isset($files[$path])) { $sheetXml = $files[$path]; break; }
            }
        }
        if ($sheetXml === null) {
            throw new \RuntimeException('No sheet found');
        }

        libxml_use_internal_errors(true);
        $sheet = simplexml_load_string($sheetXml);                   // 解析工作表 XML
        if ($sheet === false) {
            throw new \RuntimeException('Invalid sheet XML');
        }

        // ── 遍历工作表行和单元格 ──
        $rows = [];
        foreach ($sheet->sheetData->row as $row) {                  // 遍历每一行
            $rowData = [];
            $colIndex = 0;                                           // 当前列索引（处理空单元格）

            foreach ($row->c as $cell) {                            // 遍历每个单元格
                $attrs = $cell->attributes();                        // 单元格属性
                $ref   = (string)$attrs['r'];                       // 单元格引用，如 "A1", "AB10"

                // 从单元格引用中提取列字母，转为数字索引
                preg_match('/^([A-Z]+)/', $ref, $m);
                $targetIndex = self::colLetterToIndex($m[1] ?? 'A');

                // 填补中间的空单元格
                while ($colIndex < $targetIndex) { $rowData[] = ''; $colIndex++; }

                $type  = (string)($attrs['t'] ?? '');               // 单元格类型：s=共享字符串, n=数字, inlineStr=内联字符串
                $value = (string)($cell->v ?? '');                  // 单元格原始值

                if ($type === 's' && $value !== '') {
                    $value = $sharedStrings[(int)$value] ?? '';     // 通过索引查找共享字符串
                } elseif ($type === 'inlineStr') {
                    $value = (string)($cell->is->t ?? '');          // 内联字符串直接取文本
                }

                $rowData[] = $value;
                $colIndex++;
            }
            $rows[] = $rowData;
        }
        libxml_clear_errors();

        // 移除末尾的空行（CSV 尾部换行导致）
        while (!empty($rows) && self::isEmptyRow(end($rows))) array_pop($rows);

        return $rows;
    }

    /**
     * 最小化 ZIP 文件解析器
     * 手动查找 ZIP 中央目录，提取并解压所有文件
     * @return array [文件名 => 解压后内容]
     */
    private static function parseZip(string $data): array {
        $files = [];

        // 查找 EOCD（End of Central Directory）签名 PK\x05\x06
        $eocdPos = strrpos($data, "PK\x05\x06");
        if ($eocdPos === false) return $files;

        // 读取中央目录偏移量和条目总数
        $eocd = substr($data, $eocdPos + 12, 8);
        if (strlen($eocd) < 8) return $files;
        $cdOffset     = self::readUint32($eocd, 4);                  // 中央目录起始偏移
        $totalEntries = self::readUint16($eocd, 0);                  // 总条目数（含文件和目录）

        // 遍历中央目录中的每个文件条目
        $pos = $cdOffset;
        for ($i = 0; $i < $totalEntries; $i++) {
            // 检查中央目录条目签名 PK\x01\x02
            if (substr($data, $pos, 4) !== "PK\x01\x02") break;

            // 读取条目头的各个字段
            $fileNameLen = self::readUint16($data, $pos + 28);       // 文件名长度
            $extraLen    = self::readUint16($data, $pos + 30);       // 扩展字段长度
            $commentLen  = self::readUint16($data, $pos + 32);       // 注释长度
            $localOffset = self::readUint32($data, $pos + 42);       // 本地文件头偏移
            $compSize    = self::readUint32($data, $pos + 20);       // 压缩后大小
            $method      = self::readUint16($data, $pos + 10);       // 压缩方法：0=存储, 8=DEFLATE

            $name = substr($data, $pos + 46, $fileNameLen);          // 提取文件名
            $pos += 46 + $fileNameLen + $extraLen + $commentLen;     // 移动到下一个条目

            // 验证本地文件头签名 PK\x03\x04
            if (substr($data, $localOffset, 4) !== "PK\x03\x04") continue;

            // 跳过本地文件头，定位到文件内容
            $localNameLen  = self::readUint16($data, $localOffset + 26);
            $localExtraLen = self::readUint16($data, $localOffset + 28);
            $contentStart  = $localOffset + 30 + $localNameLen + $localExtraLen;

            // 提取压缩内容
            $content = substr($data, $contentStart, $compSize);

            if ($method === 8) {
                // DEFLATE 压缩：用 gzinflate 解压（PHP 内置函数）
                $content = @gzinflate($content);
                if ($content === false) continue;
            } elseif ($method !== 0) {
                // 不支持的压缩方法，跳过
                continue;
            }
            // method === 0：存储模式，无需解压

            $files[$name] = $content;                                // 存为 文件名 => 内容
        }

        return $files;
    }

    /** 从二进制字符串的指定偏移量读取 16 位无符号整数（小端序） */
    private static function readUint16(string $data, int $offset): int {
        return unpack('v', substr($data, $offset, 2))[1];
    }

    /** 从二进制字符串的指定偏移量读取 32 位无符号整数（小端序） */
    private static function readUint32(string $data, int $offset): int {
        return unpack('V', substr($data, $offset, 4))[1];
    }

    /** Excel 列字母转数字索引：A=0, B=1, Z=25, AA=26 */
    private static function colLetterToIndex(string $letters): int {
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }
        return $index - 1;
    }

    /** 判断行是否为空（所有列值 trim 后都为空） */
    private static function isEmptyRow(array $row): bool {
        foreach ($row as $v) { if (trim((string)$v) !== '') return false; }
        return true;
    }
}
