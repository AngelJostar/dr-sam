<?php

namespace App\Services\PediatricIcu;

use App\Models\MedicalUnit;
use App\Models\ProviderRequest;
use App\Support\OncologyMixtureBoard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

final class OrderSpreadsheet
{
    public const HEADERS = [
        'Tipo', 'ID mezcla', 'No. solicitud', 'Institución', 'Hospital', 'Paciente',
        'Solicitud', 'Entrega programada', 'Lote', 'Validación / envío', 'Estado',
    ];

    private const WIDTHS = [22, 27, 36, 34, 34, 40, 23, 26, 22, 20, 22];

    private const PARTS = [
        '[Content_Types].xml' => <<<'XML'
            <Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
                <Default Extension="xml" ContentType="application/xml"/>
                <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
                <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
                <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
            </Types>
            XML,
        '_rels/.rels' => <<<'XML'
            <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
            </Relationships>
            XML,
        'xl/workbook.xml' => <<<'XML'
            <workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
                <sheets><sheet name="Solicitudes UCI pediátrica" sheetId="1" r:id="rId1"/></sheets>
            </workbook>
            XML,
        'xl/_rels/workbook.xml.rels' => <<<'XML'
            <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
                <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
            </Relationships>
            XML,
        'xl/styles.xml' => <<<'XML'
            <styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
                <fonts count="2">
                    <font><sz val="11"/><color rgb="FF082441"/><name val="Calibri"/></font>
                    <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
                </fonts>
                <fills count="3">
                    <fill><patternFill patternType="none"/></fill>
                    <fill><patternFill patternType="gray125"/></fill>
                    <fill><patternFill patternType="solid"><fgColor rgb="FF007D79"/><bgColor indexed="64"/></patternFill></fill>
                </fills>
                <borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>
                <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
                <cellXfs count="2">
                    <xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>
                    <xf numFmtId="49" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1">
                        <alignment vertical="center"/>
                    </xf>
                </cellXfs>
                <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
            </styleSheet>
            XML,
    ];

    public static function cells(ProviderRequest $record, MedicalUnit $unit): array
    {
        $nutrition = $record->request_type === 'npt';

        return [
            $nutrition ? (data_get($record->payload, 'clinical_format.npt_mode') === 'ADULT' ? 'NPT adulto' : 'NPT pediátrica') : OrderBoard::SERVICES[$record->request_type],
            $nutrition ? $record->mixtureIntegration?->cbta_request_id : $record->id, $record->external_id,
            $unit->institution?->name, $unit->name, $record->patient?->full_name,
            $record->requested_at?->format('d/m/Y H:i'), $record->required_at?->format('d/m/Y H:i'),
            data_get($record->payload, 'lot'), OrderBoard::approval($record), data_get($record->payload, 'adjustment_hold') ? 'En ajuste' : OncologyMixtureBoard::statusLabel($record),
        ];
    }

    public static function filename(string $service, string $extension): string
    {
        $prefix = $service === 'npt' ? 'nutriciones-pediatricas' : 'uci-'.Str::slug(OrderBoard::SERVICES[$service]);

        return $prefix.'-'.today()->format('Ymd').'.'.$extension;
    }

    public function download(Builder $query, MedicalUnit $unit, string $service = 'npt'): StreamedResponse
    {
        return response()->streamDownload(function () use ($query, $unit) {
            $book = $sheet = false;
            try {
                $book = tempnam(sys_get_temp_dir(), 'uci');
                $sheet = tempnam(sys_get_temp_dir(), 'uci');
                if (! $book || ! $sheet) {
                    throw new RuntimeException('No se pudo reservar espacio para la exportación.');
                }
                $this->writeWorksheet($sheet, $query, $unit);
                $zip = new ZipArchive();
                if ($zip->open($book, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                    throw new RuntimeException('No se pudo abrir el libro de solicitudes.');
                }
                try {
                    foreach (self::PARTS as $name => $xml) {
                        if (! $zip->addFromString($name, $xml)) {
                            throw new RuntimeException('No se pudo generar el libro de solicitudes.');
                        }
                    }
                    if (! $zip->addFile($sheet, 'xl/worksheets/sheet1.xml')) {
                        throw new RuntimeException('No se pudo incorporar la hoja de solicitudes.');
                    }
                } finally {
                    $saved = $zip->close();
                }
                if (! $saved) {
                    throw new RuntimeException('No se pudo guardar el libro de solicitudes.');
                }
                readfile($book);
            } finally {
                foreach ([$sheet, $book] as $file) {
                    if ($file && is_file($file)) {
                        unlink($file);
                    }
                }
            }
        }, self::filename($service, 'xlsx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function writeWorksheet(string $path, Builder $query, MedicalUnit $unit): void
    {
        $stream = fopen($path, 'wb');
        try {
            fwrite($stream, '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
                .'<cols>');
            foreach (self::WIDTHS as $index => $width) {
                $n = $index + 1;
                fwrite($stream, '<col min="'.$n.'" max="'.$n.'" width="'.$width.'" customWidth="1"/>');
            }
            fwrite($stream, '</cols><sheetData>');
            $row = 1;
            fwrite($stream, $this->row($row, self::HEADERS));
            foreach ($query->lazyByIdDesc(200) as $record) {
                fwrite($stream, $this->row(++$row, self::cells($record, $unit)));
            }
            fwrite($stream, '</sheetData><autoFilter ref="A1:K'.$row.'"/></worksheet>');
        } finally {
            fclose($stream);
        }
    }

    private function row(int $number, array $cells): string
    {
        $header = $number === 1;
        $xml = '<row r="'.$number.'"'.($header ? ' ht="25" customHeight="1"' : '').'>';
        foreach ($cells as $index => $cell) {
            $reference = chr(65 + $index).$number;
            // Never infer formulas or numbers. Escape literal OOXML control codes as well as XML markup.
            $text = htmlspecialchars((string) $cell, ENT_XML1 | ENT_DISALLOWED | ENT_SUBSTITUTE, 'UTF-8');
            $text = preg_replace('/_(?=x[0-9a-f]{4}_)/i', '_x005F_', $text);
            $xml .= '<c r="'.$reference.'" t="inlineStr" s="'.(int) $header.'"><is><t xml:space="preserve">'.$text.'</t></is></c>';
        }

        return $xml.'</row>';
    }
}
