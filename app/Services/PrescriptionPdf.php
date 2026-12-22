<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\AppointmentPrescription;

/** Small dependency-free, text-based PDF renderer for protected prescription downloads. */
class PrescriptionPdf
{
    private const LEFT = 50;
    private const RIGHT = 545;

    /** @var list<string> */
    private array $pages = [];
    private string $content = '';
    private int $y = 800;

    public function render(Appointment $appointment, AppointmentPrescription $prescription): string
    {
        $appointment->loadMissing(['patient', 'doctorProfile.user']);
        $doctor = $appointment->doctorProfile;
        $doctorName = trim($doctor->professional_title.' '.$doctor->user->name);
        $this->pages = [];
        $this->content = '';
        $this->y = 800;

        // Letterhead
        $this->text($doctorName, 16, true);
        foreach ([
            collect([$doctor->qualification, $doctor->specialty])->filter()->implode(' | '),
            $doctor->license_number ? 'Registration no. '.$doctor->license_number.($doctor->issuing_authority ? ' | '.$doctor->issuing_authority : '') : '',
            collect([$doctor->workplace, $doctor->workplace_address, $doctor->city])->filter()->implode(', '),
            $doctor->phone ? 'Phone '.$doctor->phone : '',
        ] as $line) {
            if ($line !== '') $this->text($line, 9);
        }
        $this->rule(1.5);

        $issued = $prescription->published_at?->setTimezone($appointment->timezone)->format('d M Y');
        $this->text('Patient: '.($prescription->patient_name ?: $appointment->patient->name).'        Age: '.($prescription->patient_age ?: '-').'        Sex: '.($prescription->patient_sex ?: '-').'        Weight: '.($prescription->patient_weight ?: '-'), 10, true);
        $this->text('Date: '.($issued ?: '-').'        Reference: LS-APT-'.$appointment->id.'        Account holder: '.$appointment->patient->name, 9);
        $this->text('Consultation: '.$appointment->localStartsAt()->format('d M Y, g:i A').' ('.$appointment->timezone.')', 9);
        $this->text('Allergies: '.($prescription->allergies ?: 'None recorded'), 10, true);
        $this->rule(0.5);

        $this->block('PRESENTING COMPLAINTS', $prescription->symptoms);
        $this->block('DIAGNOSIS', $prescription->diagnosis);

        $this->space(6);
        $this->text('Rx', 18, true);
        foreach ($prescription->medicines ?? [] as $index => $medicine) {
            $this->space(2);
            $this->text(($index + 1).'. '.($medicine['name'] ?? ''), 11, true);
            $this->text('     '.collect([$medicine['dosage'] ?? null, $medicine['route'] ?? null, $medicine['frequency'] ?? null, filled($medicine['duration'] ?? null) ? 'for '.$medicine['duration'] : null])->filter()->implode('  |  '), 10);
            if (filled($medicine['instructions'] ?? null)) $this->text('     '.$medicine['instructions'], 9);
        }
        if (empty($prescription->medicines)) $this->text('No medicines prescribed.', 10);

        $this->block('TESTS AND INVESTIGATIONS', $prescription->investigations);
        $this->block('ADVICE AND INSTRUCTIONS', $prescription->instructions);
        $this->block('ADDITIONAL NOTES', $prescription->notes);
        $this->block('FOLLOW-UP', $prescription->follow_up);

        if ($this->y < 110) $this->breakPage();
        $this->space(36);
        $this->content .= "0.5 w 360 {$this->y} m ".self::RIGHT." {$this->y} l S\n";
        $this->y -= 14;
        $this->text($doctorName, 10, true, 360);
        $this->text('Issued electronically'.($issued ? ' on '.$issued : ''), 8, false, 360);
        $this->space(8);
        $this->text('Issued through '.config('app.name', 'Little Steps').'. Contact the prescriber before changing or stopping any medicine.', 8);
        $this->pages[] = $this->content;

        return $this->assemble();
    }

    private function block(string $heading, ?string $value): void
    {
        if (blank($value)) return;
        $this->space(8);
        $this->text($heading, 9, true);
        foreach (preg_split('/\r\n|\r|\n/', $value) as $line) $this->text($line, 10);
    }

    private function text(string $text, int $size, bool $bold = false, int $x = self::LEFT): void
    {
        $plain = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text) ?: '';
        // Helvetica averages about half the font size per character.
        $width = max(20, (int) floor((self::RIGHT - $x) / ($size * 0.5)));
        foreach (explode("\n", wordwrap($plain, $width, "\n", true)) as $segment) {
            if ($this->y < 50) $this->breakPage();
            $this->content .= 'BT /'.($bold ? 'F2' : 'F1')." {$size} Tf {$x} {$this->y} Td (".$this->escape($segment).") Tj ET\n";
            $this->y -= (int) ceil($size * 1.5);
        }
    }

    private function rule(float $weight): void
    {
        $this->y += 4;
        $this->content .= "{$weight} w ".self::LEFT." {$this->y} m ".self::RIGHT." {$this->y} l S\n";
        $this->y -= 18;
    }

    private function space(int $points): void { $this->y -= $points; }

    private function breakPage(): void
    {
        $this->pages[] = $this->content;
        $this->content = '';
        $this->y = 800;
    }

    private function assemble(): string
    {
        $count = count($this->pages);
        $kids = implode(' ', array_map(fn (int $i) => (5 + $i * 2).' 0 R', range(0, $count - 1)));
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids ['.$kids.'] /Count '.$count.' >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        foreach ($this->pages as $i => $content) {
            $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.(6 + $i * 2).' 0 R >>';
            $objects[] = '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream";
        }
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $offsets = [];
        foreach ($objects as $i => $object) { $offsets[] = strlen($pdf); $pdf .= ($i + 1)." 0 obj\n".$object."\nendobj\n"; }
        $xref = strlen($pdf); $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) $pdf .= sprintf('%010d 00000 n ', $offset)."\n";

        return $pdf."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";
    }

    private function escape(string $text): string { return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text); }
}
