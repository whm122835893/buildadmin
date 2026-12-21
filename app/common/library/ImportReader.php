<?php

namespace app\common\library;

use ZipArchive;
use SimpleXMLElement;
use RuntimeException;

/**
 * 轻量表格导入解析器（零依赖，支持 .xlsx 与 .csv/.txt）
 *
 * xlsx 原理：xlsx 即 zip 包，读取 xl/sharedStrings.xml（共享字符串）
 * 与首个工作表的 sheet XML（单元格 t="s" 共享串 / t="inlineStr" 内联串 / 默认数值）。
 * 返回值：二维字符串数组，含表头行；空行自动跳过。
 */
class ImportReader
{
    /** 允许的扩展名 */
    public const EXTENSIONS = ['xlsx', 'csv', 'txt'];

    /**
     * 读取表格文件为二维数组
     * @return array<int, array<int, string>>
     */
    public static function read(string $path, string $originalName = ''): array
    {
        $ext = strtolower(pathinfo($originalName ?: $path, PATHINFO_EXTENSION));
        if (!in_array($ext, self::EXTENSIONS, true)) {
            throw new RuntimeException('仅支持 .xlsx / .csv 格式文件');
        }
        $rows = $ext === 'xlsx' ? self::readXlsx($path) : self::readCsv($path);
        // 去除首尾空行
        while ($rows && trim(implode('', $rows[0])) === '') {
            array_shift($rows);
        }
        while ($rows && trim(implode('', end($rows))) === '') {
            array_pop($rows);
        }
        if (!$rows) {
            throw new RuntimeException('表格内容为空');
        }
        return $rows;
    }

    protected static function readCsv(string $path): array
    {
        $rows = [];
        $fh = fopen($path, 'r');
        if (!$fh) {
            throw new RuntimeException('文件无法读取');
        }
        $first = true;
        while (($line = fgetcsv($fh)) !== false) {
            if ($first) {
                // 去 UTF-8 BOM
                if (isset($line[0])) {
                    $line[0] = preg_replace('/^\xEF\xBB\xBF/', '', $line[0]);
                }
                $first = false;
            }
            $line = array_map(fn ($v) => trim((string) $v), $line);
            if (implode('', $line) !== '') {
                $rows[] = $line;
            }
        }
        fclose($fh);
        return $rows;
    }

    protected static function readXlsx(string $path): array
    {
        $zip = new ZipArchive();
        $err = $zip->open($path);
        if ($err !== true) {
            throw new RuntimeException('xlsx 文件无法打开（错误码 ' . $err . '，请确认是有效的 Excel 工作簿）');
        }
        try {
            // 1. 共享字符串表
            $shared = [];
            $ssXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($ssXml !== false && $ssXml !== '') {
                $ss = new SimpleXMLElement($ssXml);
                foreach ($ss->si as $si) {
                    // 纯文本 <si><t>…</t></si> / 富文本 <si><r><t>…</t></r>…</si>
                    // 注意：默认命名空间下 xpath('.//t') 不命中，须用属性访问
                    $text = '';
                    if (isset($si->t)) {
                        $text = (string) $si->t;
                    } elseif (isset($si->r)) {
                        foreach ($si->r as $r) {
                            $text .= (string) $r->t;
                        }
                    }
                    $shared[] = $text;
                }
            }

            // 2. 首个工作表
            $sheetPath = self::firstSheetPath($zip);
            if ($sheetPath === '') {
                throw new RuntimeException('xlsx 中没有工作表');
            }
            $sheetXml = $zip->getFromName($sheetPath);
            if ($sheetXml === false || $sheetXml === '') {
                throw new RuntimeException('工作表内容无法读取');
            }
            $sheet = new SimpleXMLElement($sheetXml);

            // 3. 逐行解析单元格
            $rows = [];
            foreach ($sheet->sheetData->row as $row) {
                $line = [];
                foreach ($row->c as $c) {
                    $ref = (string) ($c['r'] ?? '');
                    $col = self::colIndex($ref, count($line));
                    // 空洞列补齐
                    while (count($line) < $col) {
                        $line[] = '';
                    }
                    $type = (string) ($c['t'] ?? '');
                    if ($type === 's') {
                        // 共享字符串
                        $v = (string) $c->v;
                        $line[] = $shared[(int) $v] ?? '';
                    } elseif ($type === 'inlineStr') {
                        $text = '';
                        if (isset($c->is->t)) {
                            $text = (string) $c->is->t;
                        } elseif (isset($c->is->r)) {
                            foreach ($c->is->r as $r) {
                                $text .= (string) $r->t;
                            }
                        }
                        $line[] = $text;
                    } else {
                        $line[] = trim((string) ($c->v ?? ''));
                    }
                }
                if (implode('', $line) !== '') {
                    $rows[] = $line;
                }
            }
            return $rows;
        } finally {
            $zip->close();
        }
    }

    /**
     * 取首个工作表路径（workbook.xml 中第一个 sheet 的 r:id → relationships 映射）
     */
    protected static function firstSheetPath(ZipArchive $zip): string
    {
        $wbXml = $zip->getFromName('xl/workbook.xml');
        if ($wbXml === false || $wbXml === '') {
            return '';
        }
        $wb = new SimpleXMLElement($wbXml);
        $first = $wb->sheets->sheet[0] ?? null;
        if (!$first) {
            return '';
        }
        $rid = (string) ($first->attributes('r', true)['id'] ?? '');
        if ($rid === '') {
            return '';
        }
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($relsXml === false) {
            return '';
        }
        $rels = new SimpleXMLElement($relsXml);
        foreach ($rels->Relationship as $rel) {
            $attrs = $rel->attributes();
            if ((string) $attrs['Id'] === $rid) {
                $target = (string) $attrs['Target'];
                return str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . ltrim($target, '/');
            }
        }
        return '';
    }

    /**
     * 单元格引用（如 B3）→ 0 基列号；无引用时按当前列序
     */
    protected static function colIndex(string $ref, int $fallback): int
    {
        if ($ref === '' || !preg_match('/^([A-Z]+)/', strtoupper($ref), $m)) {
            return $fallback;
        }
        $col = 0;
        foreach (str_split($m[1]) as $ch) {
            $col = $col * 26 + (ord($ch) - 64);
        }
        return $col - 1;
    }
}
