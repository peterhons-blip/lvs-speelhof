<?php

namespace App\Services;

/**
 * Small, self-contained A4 printer for credentials. No remote assets, temporary
 * files, HTML renderer or external process; passwords exist only in memory.
 */
final class StudentAccessLetterPdf
{
    private static function literal(#[\SensitiveParameter] string $value): string
    {
        $value = preg_replace('/[\x00-\x1f\x7f]/u', ' ', $value) ?? '';
        $encoded = mb_convert_encoding($value, 'Windows-1252', 'UTF-8');
        if (mb_convert_encoding($encoded, 'UTF-8', 'Windows-1252') !== $value) {
            throw new \RuntimeException('Tekens niet ondersteund door PDF-lettertype.');
        }
        return strtr($encoded, ['\\'=>'\\\\', '('=>'\\(', ')'=>'\\)']);
    }

    public static function render(object $student, string $school, string $platform, string $signature, string $contact, #[\SensitiveParameter] array $passwords, ?string $logoPath = null): string
    {
        $pages=[];
        $logo=null;
        if ($logoPath && is_file($logoPath) && function_exists('imagecreatefromstring')) {
            $source=@imagecreatefromstring((string)file_get_contents($logoPath));
            if ($source) {
                $w=imagesx($source); $h=imagesy($source);
                $scaled=min(1,600/max($w,$h)); $lw=max(1,(int)($w*$scaled)); $lh=max(1,(int)($h*$scaled));
                $canvas=imagecreatetruecolor($lw,$lh);
                imagefill($canvas,0,0,imagecolorallocate($canvas,255,255,255));
                imagecopyresampled($canvas,$source,0,0,0,0,$lw,$lh,$w,$h);
                ob_start(); imagejpeg($canvas,null,85); $bytes=ob_get_clean();
                imagedestroy($source); imagedestroy($canvas);
                if (is_string($bytes) && $bytes!=='') $logo=[$bytes,$lw,$lh];
            }
        }
        foreach ([false,true] as $parents) {
            if ($parents ? !isset($passwords[1],$passwords[2]) : !isset($passwords[0])) continue;
            $out="0.09 0.18 0.30 rg\n";
            $write=static function(string $value,float $x,float $y,int $size=11,bool $bold=false) use (&$out): void {
                $out.="BT /".($bold?'F2':'F1')." $size Tf 1 0 0 1 $x $y Tm (".self::literal($value).") Tj ET\n";
            };
            $paragraph=static function(string $value,float &$y,int $size=11,int $width=87) use ($write): void {
                // Approximate conservative line length for Helvetica at 11 pt.
                foreach (explode("\n",wordwrap($value,$width,"\n",false)) as $line) { $write($line,44,$y,$size); $y-=16; }
                $y-=10;
            };
            $out.="0.75 0.87 0.89 rg 0 821 595 21 re f\n0.68 0.02 0.25 rg 0 821 105 21 re f\n0.09 0.18 0.30 rg\n";
            if ($logo) {
                $scale=min(165/$logo[1],54/$logo[2]); $dw=round($logo[1]*$scale,2); $dh=round($logo[2]*$scale,2);
                $out.="q $dw 0 0 $dh 44 ".(805-$dh)." cm /Logo Do Q\n";
            } else $write($school,44,788,15,true);
            $write('Smartschool',450,788,15,true);
            $write($parents?'Smartschool-co-account':'Smartschool-account',44,725,25,true);
            $write('JE PERSOONLIJKE TOEGANG TOT SMARTSCHOOL',44,701,11,true);
            $out.="0.93 0.96 0.97 rg 44 608 507 76 re f\n0.09 0.18 0.30 rg\n";
            $write('LEERLING',56,665,9,true); $write('KLAS',405,665,9,true);
            $fullName=trim($student->voornaam.' '.$student->naam);
            $nameSize=max(7,min(12,(int)floor(345/max(1,mb_strlen($fullName)*0.63))));
            if (mb_strlen($fullName)>76 || mb_strlen((string)$student->gebruikersnaam)>65) throw new \RuntimeException('Brief past niet op één pagina.');
            $write($fullName,56,645,$nameSize,true); $write((string)($student->klasnaam??'—'),405,645,12,true);
            $write('DATUM: '.now('Europe/Brussels')->locale('nl')->translatedFormat('l j F Y'),56,624,10);
            $y=583;
            $paragraph($parents?'Beste ouder(s) of voogd van '.$student->voornaam.',' : 'Beste '.$student->voornaam.',',$y);
            $paragraph('Op onze school gebruiken we Smartschool als digitaal leerplatform. Je vindt er berichten, lesmateriaal, taken, punten, rapporten en de schoolagenda.',$y);
            if ($parents) $paragraph('Met een persoonlijk co-account kan u de schoolloopbaan van uw kind opvolgen. Gebruik steeds uw eigen account en niet het account van uw zoon of dochter.',$y);
            else $paragraph('Vanaf vandaag kan je inloggen met onderstaande persoonlijke gegevens.',$y);
            $y-=3;
            $height=$parents?128:103;
            $out.="0.93 0.96 0.97 rg 44 ".($y-$height)." 507 $height re f\n0.09 0.18 0.30 rg\n";
            $write('Deze brief bevat persoonlijke aanmeldgegevens!',56,$y-19,11,true);
            if ($parents) {
                foreach ([1,2] as $slot) {
                    $top=$y-38-($slot-1)*42;
                    $write('CO-ACCOUNT '.$slot,56,$top,10,true);
                    $write('Gebruikersnaam: '.$student->gebruikersnaam,174,$top,mb_strlen((string)$student->gebruikersnaam)>43?8:10);
                    $write('Wachtwoord: '.$passwords[$slot],174,$top-16,12,true);
                }
            } else {
                $write('Gebruikersnaam',56,$y-45,11,true); $write($student->gebruikersnaam,174,$y-45,mb_strlen((string)$student->gebruikersnaam)>43?8:12,true);
                $write('Wachtwoord',56,$y-72,11,true); $write($passwords[0],174,$y-72,13,true);
            }
            $y-=$height+24;
            $paragraph('Smartschool: '.$platform,$y);
            $paragraph('Gebruik een recente internetbrowser of de Smartschool-app. Wijzig het tijdelijke wachtwoord bij de eerste aanmelding, bewaar je gegevens zorgvuldig en deel je wachtwoord nooit.',$y);
            $paragraph('Meer informatie en afspraken vind je in het schoolreglement. Kijk regelmatig in Smartschool voor nieuwe berichten en wijzigingen in de agenda.',$y);
            if ($y<92) throw new \RuntimeException('Brief past niet op één pagina.');
            $write($signature,44,76,11,true); $write('Smartschoolbeheerder',44,61,10); $write($contact,44,46,10);
            $pages[]=$out;
        }
        if (!$pages) throw new \RuntimeException('Geen brief geselecteerd.');
        $objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];
        $next=5; $logoRef='';
        if ($logo) {
            $i=$next++; [$bytes,$w,$h]=$logo;
            $objects[$i]='<< /Type /XObject /Subtype /Image /Width '.$w.' /Height '.$h.' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($bytes)." >>\nstream\n".$bytes."\nendstream";
            $logoRef="/XObject << /Logo $i 0 R >>";
        }
        $kids=[];
        foreach ($pages as $page) {
            $id=$next++; $stream=$next++; $kids[]="$id 0 R";
            $objects[$id]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> $logoRef >> /Contents $stream 0 R >>";
            $objects[$stream]='<< /Length '.strlen($page)." >>\nstream\n".$page."endstream";
        }
        $objects[2]='<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ',$kids).'] >>';
        ksort($objects); $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $offsets=[];
        foreach ($objects as $id=>$object) { $offsets[$id]=strlen($pdf); $pdf.="$id 0 obj\n$object\nendobj\n"; }
        $xref=strlen($pdf); $pdf.="xref\n0 $next\n0000000000 65535 f \n";
        foreach ($offsets as $offset) $pdf.=sprintf("%010d 00000 n \n",$offset);
        return $pdf."trailer\n<< /Size $next /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }
}
