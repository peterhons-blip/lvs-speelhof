<?php

namespace App\Services;

/** A4 school stationery, reconstructed from the supplied Word templates.
 * Text and credentials remain vector text; only the original artwork is embedded.
 */
final class StudentAccessLetterPdf
{
    private const W=595;
    private const H=842;
    private const NAVY='0.106 0.180 0.290';
    private const MAGENTA='0.769 0.063 0.306';
    private const PALE='0.945 0.973 0.976';
    private const PINK='0.988 0.922 0.945';
    private const SLATE='0.278 0.333 0.412';
    private const FOOTER='0.565 0.596 0.635';
    // Standard PDF Helvetica / Helvetica-Bold advance widths, indexed by WinAnsi byte.
    private const REGULAR=[0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,350,556,350,222,556,333,1000,556,556,333,1000,667,333,1000,350,611,350,350,222,222,333,333,350,556,1000,333,1000,500,333,944,350,500,667,278,333,556,556,556,556,260,556,333,737,370,556,584,333,737,333,400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500];
    private const BOLD=[0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584,350,556,350,278,556,500,1000,556,556,333,1000,667,333,1000,350,611,350,350,278,278,500,500,350,556,1000,333,1000,556,333,944,350,500,667,278,333,556,556,556,556,280,556,333,737,370,556,584,333,737,333,400,584,333,333,333,611,556,278,333,333,365,556,834,834,834,611,722,722,722,722,722,722,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,556,556,556,556,556,278,278,278,278,611,611,611,611,611,611,611,584,611,611,611,611,611,556,611,556];

    private static function encode(#[\SensitiveParameter] string $value): string
    {
        $value=preg_replace('/[\x00-\x1f\x7f]/u',' ',$value)??'';
        $encoded=mb_convert_encoding($value,'Windows-1252','UTF-8');
        if (mb_convert_encoding($encoded,'UTF-8','Windows-1252')!==$value)
            throw new \RuntimeException('Tekens niet ondersteund door PDF-lettertype.');
        return $encoded;
    }

    private static function literal(#[\SensitiveParameter] string $value): string
    {
        return strtr(self::encode($value),['\\'=>'\\\\','('=>'\\(',')'=>'\\)']);
    }

    private static function width(string $value,float $size,bool $bold=false): float
    {
        $encoded=self::encode($value); $widths=$bold?self::BOLD:self::REGULAR; $sum=0;
        for($i=0;$i<strlen($encoded);$i++) $sum+=$widths[ord($encoded[$i])];
        return $sum*$size/1000;
    }

    private static function fit(string $value,float $size,float $width,bool $bold=false): float
    {
        $actual=self::width($value,$size,$bold);
        $size=$actual>$width?floor($size*$width/$actual*10)/10:$size;
        if ($size<6.5) throw new \RuntimeException('Brief past niet op één pagina.');
        return $size;
    }

    private static function lines(string $value,float $fontSize,float $maxWidth): array
    {
        $lines=[]; $line='';
        foreach (preg_split('/\s+/u',trim($value))?:[] as $word) {
            $candidate=$line===''?$word:$line.' '.$word;
            if ($line!=='' && self::width($candidate,$fontSize)>$maxWidth) { $lines[]=$line; $line=$word; }
            else $line=$candidate;
        }
        if ($line!=='') $lines[]=$line;
        return $lines;
    }

    private static function imageData(?string $path): ?array
    {
        if (!$path || !is_file($path)) return null;
        $info=@getimagesize($path);
        if (!$info || $info[0]<1 || $info[1]<1) return null;
        if ($info[2]===IMAGETYPE_JPEG && ($info['channels']??3)===3)
            return [file_get_contents($path),$info[0],$info[1]];
        // Uploaded campus logos are PNG. Flatten transparency and keep the original proportions.
        if (!function_exists('imagecreatefromstring')) return null;
        $source=@imagecreatefromstring((string)file_get_contents($path));
        if (!$source) return null;
        $w=imagesx($source); $h=imagesy($source);
        $scale=min(1,1200/max($w,$h)); $lw=max(1,(int)($w*$scale)); $lh=max(1,(int)($h*$scale));
        $canvas=imagecreatetruecolor($lw,$lh); imagefill($canvas,0,0,imagecolorallocate($canvas,255,255,255));
        imagecopyresampled($canvas,$source,0,0,0,0,$lw,$lh,$w,$h);
        ob_start(); imagejpeg($canvas,null,94); $bytes=ob_get_clean();
        imagedestroy($source); imagedestroy($canvas);
        return is_string($bytes) && $bytes!==''?[$bytes,$lw,$lh]:null;
    }

    private static function page(object $student,string $school,string $platform,string $signature,string $contact,
        #[\SensitiveParameter] array $passwords,bool $parents,array $images,string $footer,bool $compact=false): string
    {
        $out=''; $x=22; $right=565; $width=$right-$x;
        $rect=static function(float $x,float $top,float $w,float $h,string $color) use (&$out): void {
            $out.=$color." rg $x ".(self::H-$top-$h)." $w $h re f\n";
        };
        $write=static function(string $value,float $x,float $baseline,float $size=10.5,bool $bold=false,string $color=self::NAVY) use (&$out): void {
            $out.=$color." rg BT /".($bold?'F2':'F1')." $size Tf 1 0 0 1 $x ".(self::H-$baseline)." Tm (".self::literal($value).") Tj ET\n";
        };
        $line=static function(float $x1,float $y,float $x2,string $color,float $weight=.6) use (&$out): void {
            $out.=$color." RG $weight w $x1 ".(self::H-$y)." m $x2 ".(self::H-$y)." l S\n";
        };
        $drawImage=static function(string $name,float $x,float $top,float $w,float $h) use (&$out): void {
            $out.="q $w 0 0 $h $x ".(self::H-$top-$h)." cm /$name Do Q\n";
        };
        $font=$compact?($parents?9.8:10):($parents?10.25:10.5);
        $leading=$compact?13.1:($parents?14.3:15);
        $paragraph=static function(string $value,float &$y,float $gap=11) use ($write,$x,$width,$font,$leading,$compact): void {
            foreach(self::lines($value,$font,$width) as $text) {
                $write($text,$x,$y,self::fit($text,$font,$width));
                $y+=$leading;
            }
            $y+=($compact?max(5,$gap-3):$gap);
        };
        $greeting=static function(string $prefix,string $name,float $y) use ($write,$x,$width,$font): void {
            $write($prefix,$x,$y,$font);
            $offset=self::width($prefix,$font);
            $write($name,$x+$offset,$y,self::fit($name,$font,$width-$offset,true),true,self::MAGENTA);
        };

        // Exact stationery artwork from the template, no external requests.
        $drawImage('Pattern',0,0,self::W,self::H);
        if (isset($images['Logo'])) {
            [, $iw,$ih]=$images['Logo'];
            $s=min(184/$iw,55/$ih); $w=round($iw*$s,2); $h=round($ih*$s,2);
            $drawImage('Logo',30,32+(55-$h)/2,$w,$h);
        } else {
            // A campus without its own uploaded logo must not inherit Speelhof's logo.
            $write($school,22,54,self::fit($school,15,320,true),true);
        }
        [, $sw,$sh]=$images['Smartschool'];
        $w=184; $h=round($w*$sh/$sw,2);
        $drawImage('Smartschool',560-$w,39,$w,$h);

        $write($parents?'Smartschool-co-account':'Smartschool-account',$x,129,19,true);
        $write('JE PERSOONLIJKE TOEGANG TOT SMARTSCHOOL',$x,150,9,true,self::MAGENTA);
        $top=$parents?165:183;
        $rect(14,$top,550,43,self::PALE);
        $date=now('Europe/Brussels')->locale('nl')->translatedFormat('l j F Y');
        $values=[trim($student->voornaam.' '.$student->naam),(string)($student->klasnaam??'—'),$parents?$date:ucfirst($date)];
        foreach (['LEERLING','KLAS','DATUM'] as $i=>$label) {
            $left=22+183*$i;
            $write($label,$left,$top+14,8,true,self::SLATE);
            $write($values[$i],$left,$top+31,self::fit($values[$i],10.7,175,true),true,self::MAGENTA);
        }
        $stripe=$top+57;
        $rect(14,$stripe,550,25,self::NAVY);
        $notice='Deze brief bevat je persoonlijke code!';
        $write($notice,(self::W-self::width($notice,10.5,true))/2,$stripe+16,10.5,true,'1 1 1');
        $y=$stripe+52;
        $name=(string)$student->voornaam; $username=(string)$student->gebruikersnaam;
        if ($parents) {
            $greeting('Beste ouder(s) van ',$name,$y);
            $greeting('Beste voogd van ',$name,$y+16);
            $y+=42;
            $paragraph('Uw zoon of dochter heeft via een eigen gebruikersnaam en wachtwoord toegang tot het Smartschoolplatform van onze school. Smartschool speelt een belangrijke rol in de dagelijkse schoolwerking. Via Smartschool kunnen leerlingen onder andere communiceren met leerkrachten, lesmateriaal en documenten raadplegen, taken en opdrachten indienen en hun punten, rapporten en agenda bekijken. Ook belangrijke berichten en informatie vanuit de school worden via Smartschool verspreid.',$y,15);
            $paragraph('Ook als ouder of voogd kan u Smartschool raadplegen en zo de schoolloopbaan van uw zoon of dochter mee opvolgen. Hiervoor ontvangt u onderstaande persoonlijke co-accounts. Hiermee krijgt u toegang tot de informatie die voor u als ouder of voogd beschikbaar is, zonder dat u hiervoor het account van uw zoon of dochter hoeft te gebruiken.',$y,13);
            $write('Je persoonlijke co-accounts:',$x,$y,12,true);
            $box=$y+13;
            foreach ([1,2] as $slot) {
                $rect($x,$box,166,50,self::NAVY);
                $rect($x+166,$box,$width-166,50,self::PALE);
                $write('CO-ACCOUNT '.$slot,$x+10,$box+19,10.5,true,'1 1 1');
                foreach ([['Gebruikersnaam: ',$username,19],['Wachtwoord: ',$passwords[$slot],36]] as [$label,$value,$offset]) {
                    $left=$x+176; $w=self::width($label,10,true); $write($label,$left,$box+$offset,10,true);
                    $write($value,$left+$w,$box+$offset,self::fit($value,10,$right-$left-$w-8,true),true,self::MAGENTA);
                }
                $box+=67;
            }
            $y=$box+9;
            $paragraph('U vindt Smartschool op '.$platform.' of via de Smartschool-app.',$y,11);
            $paragraph('Gebruik steeds uw eigen co-account en niet het account van uw zoon of dochter. Zo beschikt u over de juiste toegang en ontvangt u ook de communicatie die specifiek voor ouders of voogden bestemd is. Meer informatie over het gebruik van Smartschool vindt u terug in het schoolreglement.',$y,11);
            $paragraph('Tip: meld u regelmatig aan met uw eigen co-account. Zo kan u berichten van de school opvolgen en op de hoogte blijven van de schoolloopbaan van uw zoon of dochter.',$y,6);
        } else {
            $greeting('Beste ',$name,$y);
            $y+=28;
            $paragraph('Op onze school gebruiken we Smartschool als digitaal leerplatform. Smartschool speelt een belangrijke rol in je dagelijkse schoolwerking en wordt zowel tijdens als buiten de lessen gebruikt.',$y,12);
            $paragraph('Via Smartschool kan je onder andere communiceren met je leerkrachten, documenten en lesmateriaal raadplegen, taken en opdrachten indienen, je punten en rapporten bekijken, je schoolagenda raadplegen en belangrijke berichten en informatie van de school ontvangen.',$y,11);
            $write('Vanaf vandaag kan je inloggen met de volgende gegevens:',$x,$y,$font);
            $box=$y+9;
            $rect($x,$box,137,60,self::PALE); $rect($x+137,$box,$width-137,60,self::PINK);
            $write('Gebruikersnaam',$x+10,$box+18,$font); $write('Wachtwoord',$x+10,$box+48,$font);
            $write($username,$x+148,$box+18,self::fit($username,10.7,$width-158,true),true,self::MAGENTA);
            $write($passwords[0],$x+148,$box+48,10.7,true,self::MAGENTA);
            $y=$box+86;
            $write('Je vindt ons Smartschoolplatform via:',$x,$y,$font);
            $y+=16;
            $linkSize=self::fit($platform,10.5,$width,true);
            $write($platform,$x,$y,$linkSize,true,self::MAGENTA);
            $line($x,$y+1,$x+self::width($platform,$linkSize,true),self::MAGENTA,.5);
            $y+=27;
            $paragraph('Gebruik bij voorkeur een recente versie van je internetbrowser. Je kan Smartschool ook gebruiken via de Smartschool-app op je smartphone of tablet.',$y,10);
            $paragraph('Bewaar je gebruikersnaam en wachtwoord zorgvuldig en deel je wachtwoord nooit met anderen.',$y,10);
            $paragraph('Meer informatie over het gebruik van Smartschool en de afspraken die hierover gelden, vind je terug in het schoolreglement.',$y,13);
            $paragraph('Tip: kijk regelmatig in Smartschool voor nieuwe berichten, taken en wijzigingen in je agenda. Zo blijf je op de hoogte van wat er op school gebeurt.',$y,13);
        }
        // Keep all text above the original footer; use slightly tighter text only when needed.
        $y=max($y,$parents?732:716);
        if ($y+30>777) throw new \RuntimeException('Brief past niet op één pagina.');
        $write($signature,$x,$y,self::fit($signature,10.5,$width,true),true);
        $write($parents?$contact:'Smartschoolbeheerder',$x,$y+15,self::fit($parents?$contact:'Smartschoolbeheerder',10,$width));
        $write($parents?'Smartschoolbeheerder':$contact,$x,$y+30,self::fit($parents?'Smartschoolbeheerder':$contact,10,$width));
        $line($x,789,573,'0.83 0.89 0.90');
        $heading=mb_strtoupper($school,'UTF-8');
        $write($heading,$x,805,self::fit($heading,8.5,551,true),true,self::FOOTER);
        if ($footer!=='') $write($footer,$x,817,self::fit($footer,8.2,551),false,self::FOOTER);
        return $out;
    }

    /** One Tichelrij letter per account. The supplied campus artwork contains no pupil data. */
    private static function tichelrijPage(object $student,string $platform,string $signature,string $contact,
        #[\SensitiveParameter] string $password,int $slot,string $footer,bool $compact=false): string
    {
        $out=''; $x=48; $right=550; $width=$right-$x;
        $parents=$slot!==0;
        $font=$compact?11:11.8; $leading=$compact?15.5:17.2;
        $write=static function(string $value,float $left,float $baseline,float $size=11.8,bool $bold=false,string $color=self::NAVY) use (&$out): void {
            $out.=$color." rg BT /".($bold?'F2':'F1')." $size Tf 1 0 0 1 $left ".(self::H-$baseline)." Tm (".self::literal($value).") Tj ET\n";
        };
        $drawImage=static function(string $name,float $left,float $top,float $w,float $h) use (&$out): void {
            $out.="q $w 0 0 $h $left ".(self::H-$top-$h)." cm /$name Do Q\n";
        };
        $paragraph=static function(string $value,float &$y,float $gap=14) use ($write,$x,$width,$font,$leading,$compact): void {
            foreach(self::lines($value,$font,$width) as $line) {
                $write($line,$x,$y,self::fit($line,$font,$width));
                $y+=$leading;
            }
            $y+=$compact?max(7,$gap-4):$gap;
        };
        $pair=static function(string $label,string $value,float $left,float $y,float $maxWidth,bool $bold=true) use ($write): void {
            $size=11.8; $offset=self::width($label,$size,true);
            $write($label,$left,$y,$size,true,self::MAGENTA);
            $write($value,$left+$offset,$y,self::fit($value,$size,$maxWidth-$offset,$bold),$bold);
        };
        $drawImage('TichelrijHeader',41,36,514,70.1);
        $pair('Leerling: ',trim($student->voornaam.' '.$student->naam),$x,135,315);
        $pair('Klas: ',(string)($student->klasnaam??'—'),$x,152,315);
        $pair('Datum: ',now('Europe/Brussels')->locale('nl')->translatedFormat('j F Y'),372,132,178,false);
        $pair('Betreft: ',$parents?'Smartschool-co-account '.$slot:'Smartschool-account',372,149,178);
        $write($parents?'Beste':'Beste leerling',$x,190,$font);
        $y=226;
        $paragraph($parents
            ?'Op GO! Atheneum Sint-Truiden Campus Tichelrij gebruiken wij Smartschool als ons centraal digitaal schoolplatform. Via uw persoonlijk ouderaccount (co-account) blijft u vlot op de hoogte van het reilen en zeilen op school en kunt u de schoolloopbaan van uw kind mee opvolgen.'
            :'Op GO! Atheneum Sint-Truiden Campus Tichelrij gebruiken wij Smartschool als ons centraal digitaal schoolplatform. Via je persoonlijk leerlingenaccount heb je altijd en overal toegang tot je lesmateriaal en blijf je vlot op de hoogte van alles wat er op school gebeurt.',$y,19);
        $write($parents?'Via Smartschool kunt u onder meer:':'Via Smartschool kan je onder meer:',$x,$y,$font);
        $y+=$leading;
        $items=$parents?[
            'communiceren met leerkrachten, leerlingenbegeleiding en directie;',
            'de schoolagenda, taken en toetsen in de planner raadplegen;',
            'de resultaten en evaluaties van uw kind bekijken;',
            'mededelingen opvolgen.',
        ]:[
            'je lessenrooster, taken en toetsen in de planner raadplegen;',
            'vakdocumenten en lesmateriaal downloaden;',
            'taken en opdrachten digitaal indienen;',
            'berichten sturen naar je leerkrachten en leerlingenbegeleiding;',
            'je resultaten en evaluaties bekijken;',
            'belangrijke mededelingen opvolgen.',
        ];
        foreach ($items as $item) {
            $write('•',$x+9,$y,$font);
            $write($item,$x+21,$y,self::fit($item,$font,$width-21));
            $y+=$leading;
        }
        $y+=$compact?13:19;
        $paragraph($parents
            ?'Vanaf vandaag kunt u zich aanmelden met onderstaande gegevens (ook via de gratis Smartschool-app op uw smartphone):'
            :'Vanaf vandaag kan je je aanmelden met onderstaande gegevens (ook via de gratis Smartschool-app op jouw smartphone):',$y,0);
        foreach (['Gebruikersnaam: '=> (string)$student->gebruikersnaam,'Wachtwoord: '=>$password] as $label=>$value) {
            $offset=self::width($label,$font);
            $write($label,$x,$y,$font);
            $write($value,$x+$offset,$y,self::fit($value,$font,$width-$offset));
            $y+=$leading;
        }
        $y+=$compact?12:19;
        $write('Het Smartschoolplatform vind je op het adres:',$x,$y,$font);
        $y+=$leading;
        $write($platform,$x,$y,self::fit($platform,$font,$width));
        $y+=$leading+($compact?10:17);
        $paragraph($parents
            ?'Wij raden aan om Smartschool minstens wekelijks te raadplegen, zodat u geen belangrijke informatie mist. Meer informatie over het gebruik van Smartschool vindt u terug in het schoolreglement.'
            :'Raadpleeg Smartschool dagelijks. Meer informatie over het gebruik van Smartschool vind je terug in het schoolreglement.',$y,16);
        // Diagonal pink/blue footer, as in the campus originals.
        $shade=$parents?'0.902 0.957 0.965':'0.969 0.859 0.886';
        $out.=$shade." rg 0 106 m 595 159 l 595 0 l 0 0 l h f\n";
        $y=max($y,$parents?645:658);
        if ($y+48>725) throw new \RuntimeException('Brief past niet op één pagina.');
        $write('Met vriendelijke groeten,',$x,$y,$font);
        $write($signature,$x,$y+17,self::fit($signature,$font,310,true),true,self::MAGENTA);
        $write($contact,$x,$y+30,self::fit($contact,$font,310));
        $write('Smartschoolbeheerder',$x,$y+47,$font,true);
        $write('Atheneum Sint-Truiden',$x,774,12,true,self::MAGENTA);
        if ($footer==='') {
            $write('Campus Tichelrij',$x,792,10,true);
            $write('Tichelrijlaan 1',$x,807,10);
            $write('3800 Sint-Truiden',$x,822,10);
            $write('011 68 21 24',150,792,10);
            $write('www.atheneumsinttruiden.be',150,807,10);
            $write('info.tichelrij@atheneumsinttruiden.be',150,822,9.7,true,self::MAGENTA);
        } else {
            $write('Campus Tichelrij',$x,790,10,true);
            $lineY=804;
            foreach (self::lines($footer,9.2,310) as $line) {
                if ($lineY>830) throw new \RuntimeException('Brief past niet op één pagina.');
                $write($line,$x,$lineY,self::fit($line,9.2,310));
                $lineY+=12;
            }
        }
        $drawImage($parents?'TichelrijParentBadges':'TichelrijStudentBadges',369,759,194,77);
        return $out;
    }

    /** One safe filename for HTTP downloads and print-mail attachments. */
    public static function filename(object $student,string $scope): string
    {
        $type=match($scope) {
            'student'=>'Leerling',
            'parents'=>'Co-accounts',
            'co1'=>'Co-account 1',
            'co2'=>'Co-account 2',
            'all'=>'Leerling en co-accounts',
        };
        $part=static function (?string $value,string $fallback): string {
            $ascii=\Illuminate\Support\Str::ascii($value??'');
            $clean=preg_replace("/[^a-zA-Z0-9'-]+/",' ',$ascii);
            return trim(substr($clean,0,50)," '-") ?: $fallback;
        };
        return implode(' - ',[
            $part($student->naam??null,'Naam onbekend'),
            $part($student->voornaam??null,'Voornaam onbekend'),
            $part($student->klasnaam??null,'Geen klas'),
            'Smartschool '.$type,
        ]).'.pdf';
    }

    /** Keep each co-account's credentials isolated in Tichelrij mail attachments. */
    public static function attachments(object $student,string $school,string $platform,string $signature,string $contact,
        #[\SensitiveParameter] array $passwords,?string $logoPath=null,string $footer='',string $template='speelhof'): array
    {
        $attachments=[];
        $render=fn(array $codes)=>self::render($student,$school,$platform,$signature,$contact,$codes,$logoPath,$footer,$template);
        if (isset($passwords[0])) $attachments[self::filename($student,'student')]=$render([0=>$passwords[0]]);
        if ($template==='tichelrij') {
            foreach ([1,2] as $slot) if (isset($passwords[$slot])) $attachments[self::filename($student,'co'.$slot)]=$render([$slot=>$passwords[$slot]]);
        } elseif (isset($passwords[1],$passwords[2])) {
            $attachments[self::filename($student,'parents')]=$render([1=>$passwords[1],2=>$passwords[2]]);
        }
        return $attachments;
    }

    public static function render(object $student,string $school,string $platform,string $signature,string $contact,
        #[\SensitiveParameter] array $passwords,?string $logoPath=null,string $footer='',string $template='speelhof'): string
    {
        $art=resource_path('letters');
        $pages=[];
        if ($template==='tichelrij') {
            $images=['TichelrijHeader'=>self::imageData($art.'/tichelrij-header.jpg'),
                'TichelrijStudentBadges'=>self::imageData($art.'/tichelrij-badges-student.jpg'),
                'TichelrijParentBadges'=>self::imageData($art.'/tichelrij-badges-parent.jpg')];
            if (in_array(null,$images,true)) throw new \RuntimeException('Briefsjabloon ontbreekt.');
            foreach ([0,1,2] as $slot) {
                if (!isset($passwords[$slot])) continue;
                try { $pages[]=self::tichelrijPage($student,$platform,$signature,$contact,$passwords[$slot],$slot,$footer); }
                catch (\RuntimeException $e) {
                    if ($e->getMessage()!=='Brief past niet op één pagina.') throw $e;
                    $pages[]=self::tichelrijPage($student,$platform,$signature,$contact,$passwords[$slot],$slot,$footer,true);
                }
            }
        } else {
            $images=['Pattern'=>self::imageData($art.'/pattern.jpg'),'Smartschool'=>self::imageData($art.'/smartschool-logo.jpg')];
            if (!$images['Pattern'] || !$images['Smartschool']) throw new \RuntimeException('Briefsjabloon ontbreekt.');
            if ($logo=self::imageData($logoPath)) $images['Logo']=$logo;
            foreach ([false,true] as $parents) {
                if ($parents?!isset($passwords[1],$passwords[2]):!isset($passwords[0])) continue;
                try { $pages[]=self::page($student,$school,$platform,$signature,$contact,$passwords,$parents,$images,$footer); }
                catch (\RuntimeException $e) {
                    if ($e->getMessage()!=='Brief past niet op één pagina.') throw $e;
                    $pages[]=self::page($student,$school,$platform,$signature,$contact,$passwords,$parents,$images,$footer,true);
                }
            }
        }
        if (!$pages) throw new \RuntimeException('Geen brief geselecteerd.');
        $objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];
        $next=5; $refs=[];
        foreach ($images as $key=>[$bytes,$w,$h]) {
            $id=$next++;
            $objects[$id]='<< /Type /XObject /Subtype /Image /Width '.$w.' /Height '.$h.' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($bytes)." >>\nstream\n".$bytes."\nendstream";
            $refs[]="/$key $id 0 R";
        }
        $kids=[];
        foreach ($pages as $page) {
            $id=$next++; $stream=$next++; $kids[]="$id 0 R";
            $objects[$id]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> /XObject << ".implode(' ',$refs)." >> >> /Contents $stream 0 R >>";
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
