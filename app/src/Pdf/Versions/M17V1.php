<?php
declare(strict_types=1);
namespace M17\Pdf\Versions;

use M17\Config;
use setasign\Fpdi\Tcpdf\Fpdi;

final class M17V1
{
    private array $schema;
    private array $layout;
    public function __construct(private Config $config, private \M17\Form\Contract $contract)
    {
        $this->schema = json_decode(file_get_contents($contract->path('schema')), true, 128, JSON_THROW_ON_ERROR);
        $this->layout = json_decode(file_get_contents($contract->path('layout')), true, 128, JSON_THROW_ON_ERROR);
    }
    private function value(array $data, string $path): mixed
    { foreach (explode('.', $path) as $key) { $data = $data[$key] ?? null; if (!is_array($data)) { return $data; } } return $data; }
    private function display(mixed $value, string $type): string
    {
        if ($value === null) { return ''; }
        if ($type === 'month') { return substr($value, 5, 2) . '/' . substr($value, 0, 4); }
        if (str_starts_with($type, 'date-')) {
            return match($type) { 'date-day' => substr($value, 8, 2), 'date-month' => substr($value, 5, 2), default => substr($value, 0, 4) };
        }
        return is_bool($value) ? ($value ? 'Yes' : 'No') : (string) $value;
    }
    public function generate(array $application, array $signature, string $destination): void
    {
        if (!defined('K_PATH_CACHE')) { define('K_PATH_CACHE', $this->config->directory('pdf-cache') . DIRECTORY_SEPARATOR); }
        $template = $this->contract->path('template');
        if (!hash_equals($this->layout['templateSha256'], hash_file('sha256', $template))) { throw new \RuntimeException('PDF template checksum mismatch.'); }
        $data = json_decode($application['form_data'], true, 64, JSON_THROW_ON_ERROR);
        $data['q24'] = $signature;
        $pdf = new Fpdi('P', 'pt');
        $pdf->setPrintHeader(false); $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0); $pdf->SetAutoPageBreak(false, 0);
        $pdf->setCellPaddings(2, 2, 2, 2); $pdf->setCellHeightRatio(1.2);
        $pdf->SetCreator('Formulario M17'); $pdf->SetTitle($application['reference_code']);
        $pdf->SetFont('dejavusans', '', 10);
        $count = $pdf->setSourceFile($template);
        $annex = [];
        // If one cell overflows, the whole question goes to an annex. This keeps
        // table rows and their cross-references unambiguous and never truncates data.
        foreach ($this->layout['tableRows'] as $path => $rows) {
            $value = $this->value($data, $path);
            if (is_array($value) && count($value) > $rows) { $annex[(int) substr(explode('.', $path)[0], 1)] = true; }
        }
        foreach ($this->layout['cells'] as $cell) {
            if (in_array($cell['type'], ['check', 'signature'], true)) { continue; }
            $text = $this->display($this->value($data, $cell['path']), $cell['type']);
            [, , $w, $h] = $cell['rect'];
            if ($text !== '' && $pdf->getStringHeight($w, $text) > $h - 1) { $annex[$cell['question']] = true; }
        }
        // The signer must remain on the declaration, even if their long name is annexed.
        $marked = [];
        for ($page = 1; $page <= $count; $page++) {
            $tpl = $pdf->importPage($page);
            $size = $pdf->getTemplateSize($tpl);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($tpl);
            foreach ($this->layout['cells'] as $cell) {
                if ($cell['page'] !== $page) { continue; }
                $q = $cell['question']; [$x, $y, $w, $h] = $cell['rect'];
                $value = $this->value($data, $cell['path']);
                if (isset($annex[$q]) && !($q === 24 && $cell['type'] !== 'text')) {
                    if (!isset($marked[$q]) && $cell['type'] === 'text') {
                        $label = 'Ver Anexo - Pregunta #' . $q;
                        $pdf->SetFont('dejavusans', '', 8);
                        $pdf->MultiCell($w, $h, $label, 0, 'L', false, 1, $x, $y, true, 0, false, true, $h);
                        $marked[$q] = true;
                        $pdf->SetFont('dejavusans', '', 10);
                    }
                    continue;
                }
                if ($value === null || $value === '') { continue; }
                if ($cell['type'] === 'check') {
                    if ($value === $cell['value']) {
                        $pdf->SetLineWidth(1.2);
                        $pdf->Line($x + 2, $y + 2, $x + $w - 2, $y + $h - 2);
                        $pdf->Line($x + $w - 2, $y + 2, $x + 2, $y + $h - 2);
                    }
                } elseif ($cell['type'] === 'signature') {
                    $bytes = base64_decode($value, true); $info = getimagesizefromstring($bytes);
                    $scale = min(($w-4)/$info[0], ($h-4)/$info[1]);
                    $pdf->Image('@' . $bytes, $x+2, $y+2, $info[0]*$scale, $info[1]*$scale, 'PNG');
                } else {
                    $pdf->MultiCell($w, $h, $this->display($value, $cell['type']), 0, 'L', false, 1, $x, $y, true, 0, false, true, $h);
                }
            }
        }
        ksort($annex);
        foreach (array_keys($annex) as $q) {
            $this->annex($pdf, $q, $data['q' . $q] ?? [], $application['reference_code']);
        }
        $pdf->Output($destination, 'F');
    }
    private function lines(mixed $value, array $schema, string $prefix = ''): array
    {
        if ($value === null) { return [$prefix . 'Not provided / not applicable']; }
        if (($schema['type'] ?? '') === 'object') {
            $lines = [];
            foreach ($schema['properties'] as $key => $child) {
                // Signature image and server audit metadata never become prose in the PDF.
                if (in_array($key, ['signature_png_base64', 'ip', 'user_agent', 'actor_id'], true)) { continue; }
                if (!array_key_exists($key, $value)) { continue; }
                $lines = array_merge($lines, $this->lines($value[$key], $child, $prefix . ($child['title'] ?? $key) . ': '));
            }
            return $lines;
        }
        if (($schema['type'] ?? '') === 'array') {
            $lines = [];
            foreach ($value as $i => $row) { $lines = array_merge($lines, [$prefix . 'Record ' . ($i+1)], $this->lines($row, $schema['items'])); }
            return $lines;
        }
        if (($schema['x-ui'] ?? '') === 'month') { $value = $this->display($value, 'month'); }
        elseif (($schema['format'] ?? '') === 'date') { $value = substr($value, 8, 2) . '/' . substr($value, 5, 2) . '/' . substr($value, 0, 4); }
        return [$prefix . (is_bool($value) ? ($value ? 'Yes' : 'No') : (string) $value)];
    }
    private function annex(Fpdi $pdf, int $q, mixed $answer, string $reference): void
    {
        $newPage = function () use ($pdf, $q, $reference): void {
            $pdf->AddPage('P', [595.56, 842.04]);
            $pdf->SetFont('dejavusans', 'B', 12);
            $pdf->SetTextColor(12, 105, 110);
            $pdf->MultiCell(505, 20, 'ANEXO DE CONTINUACIÓN - FORMULARIO M17', 0, 'L', false, 1, 45, 35);
            $pdf->SetFont('dejavusans', '', 10); $pdf->SetTextColor(0, 0, 0);
            $pdf->MultiCell(505, 18, $reference . ' | Pregunta #' . $q . ' | Página ' . $pdf->getPage(), 0, 'L', false, 1, 45, 59);
            $pdf->SetXY(45, 90);
        };
        $newPage();
        $lines = [$this->schema['properties']['q' . $q]['title'], '', ...$this->lines($answer, $this->schema['properties']['q' . $q])];
        // Split by actual measured line height, preserving every Unicode character.
        foreach ($lines as $line) {
            if ($line === '') { $pdf->SetY($pdf->GetY() + 10); continue; }
            while ($line !== '') {
                $available = 790 - $pdf->GetY();
                if ($available < 20) { $newPage(); $available = 700; }
                // One A4 page holds far fewer than 8000 glyphs at 10pt: bounds measurement cost.
                $length = mb_strlen($line); $lo = 1; $hi = min($length, 8000); $fit = 0;
                while ($lo <= $hi) {
                    $mid = intdiv($lo + $hi, 2);
                    if ($pdf->getStringHeight(505, mb_substr($line, 0, $mid)) <= $available) { $fit = $mid; $lo = $mid + 1; }
                    else { $hi = $mid - 1; }
                }
                if ($fit === 0) { $newPage(); continue; }
                if ($fit < $length) {
                    $boundary = mb_strrpos(mb_substr($line, 0, $fit), ' ');
                    if ($boundary !== false && $boundary > 0) { $fit = $boundary + 1; }
                }
                $part = mb_substr($line, 0, $fit);
                $height = $pdf->getStringHeight(505, $part);
                $pdf->MultiCell(505, $height, $part, 0, 'L', false, 1, 45, $pdf->GetY(), true, 0, false, true);
                $line = mb_substr($line, $fit);
                if ($line !== '') { $newPage(); }
            }
            $pdf->SetY($pdf->GetY() + 5);
        }
    }
}
