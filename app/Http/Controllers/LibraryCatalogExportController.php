<?php

namespace App\Http\Controllers;

use App\Services\LibraryAccess;
use App\Services\LibraryReservations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LibraryCatalogExportController extends Controller
{
    private function filters(Request $request): array
    {
        $filters=$request->validate([
            'q'=>'nullable|string|max:255','category'=>'nullable|string|max:255',
            'authors'=>'nullable|string|max:255','location'=>'nullable|string|max:120',
            'condition'=>'nullable|in:nieuw,goed,gebruikt,beschadigd',
            'availability'=>'nullable|in:available,unavailable',
            'qr'=>'nullable|in:confirmed,pending',
            'from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d',
            'mode'=>'nullable|in:copies,titles','sort'=>'nullable|in:title,title_desc,author,location,recent',
            'sort_column'=>'nullable|in:title,author,isbn,category,publisher,year,count,location,barcode,condition,status,qr,registration',
            'sort_direction'=>'nullable|in:asc,desc',
            'format'=>'nullable|in:xlsx,csv',
        ]);
        $legacy=['title'=>['title','asc'],'title_desc'=>['title','desc'],'author'=>['author','asc'],'location'=>['location','asc'],'recent'=>['registration','desc']];
        [$column,$direction]=$legacy[$filters['sort']??'title'];
        $column=$filters['sort_column']??$column;
        $direction=$filters['sort_direction']??$direction;
        if (!isset($this->sortColumns(($filters['mode']??'copies')==='titles')[$column])) { $column='title'; $direction='asc'; }
        $filters['sort_column']=$column;
        $filters['sort_direction']=$direction;
        return $filters;
    }

    private function sortColumns(bool $titles): array
    {
        $common=['title'=>'b.title','author'=>'b.authors','isbn'=>'b.isbn','category'=>'b.category','publisher'=>'b.publisher','year'=>'b.published_year'];
        return $common+($titles?['count'=>'copies_count','location'=>'locations','registration'=>'latest_registration']:['barcode'=>'c.barcode','location'=>'c.shelf_location','condition'=>'c.condition','status'=>'actual_status','qr'=>'c.qr_printed_at','registration'=>'c.created_at']);
    }

    private function rows(array $f)
    {
        $q=\App\Services\SchoolData::table('library_copies as c')->join('library_books as b',fn($join)=>\App\Services\SchoolData::joinOn($join,'library_books as b','b.id','=','c.book_id'));
        $available=fn($x)=>app(LibraryReservations::class)->available($x->where('c.status','beschikbaar'),'c.id');
        foreach (['category'=>'b.category','authors'=>'b.authors','condition'=>'c.condition'] as $key=>$column) {
            if (!empty($f[$key])) $q->where($column,$f[$key]);
        }
        if (($f['location']??'')==='__missing__') $q->where(fn($x)=>$x->whereNull('c.shelf_location')->orWhereRaw("TRIM(c.shelf_location) = ''"));
        elseif (!empty($f['location'])) $q->where('c.shelf_location',$f['location']);
        if (!empty($f['q'])) {
            $term='%'.addcslashes($f['q'],'%_\\').'%';
            $q->where(fn($x)=>$x->where('b.title','like',$term)->orWhere('b.authors','like',$term)->orWhere('b.isbn','like',$term)->orWhere('c.barcode','like',$term));
        }
        if (($f['availability']??'')==='available') $available($q);
        if (($f['availability']??'')==='unavailable') {
            $q->whereNotIn('c.id',$available(\App\Services\SchoolData::table('library_copies as c')->select('c.id')));
        }
        if (($f['qr']??'')==='confirmed') $q->whereNotNull('c.qr_printed_at');
        if (($f['qr']??'')==='pending') $q->whereNull('c.qr_printed_at');
        if (!empty($f['from'])) $q->where('c.created_at','>=',$f['from'].' 00:00:00');
        if (!empty($f['to'])) $q->where('c.created_at','<=',$f['to'].' 23:59:59');
        return $q;
    }

    private function listing(array $filters)
    {
        $q=$this->rows($filters);
        $titles=($filters['mode']??'copies')==='titles';
        $q->select('b.id as book_id','b.title','b.authors','b.isbn','b.category','b.publisher','b.published_year');
        if ($titles) {
            $q->selectRaw("COUNT(*) AS copies_count, GROUP_CONCAT(DISTINCT NULLIF(c.shelf_location,'') ORDER BY c.shelf_location SEPARATOR ' / ') AS locations, MAX(c.created_at) AS latest_registration")
                ->groupBy('b.id','b.title','b.authors','b.isbn','b.category','b.publisher','b.published_year');
        } else {
            $q->addSelect('c.id as copy_id','c.barcode','c.shelf_location','c.condition','c.status','c.created_at','c.qr_printed_at');
            $holdScope=\App\Services\SchoolData::hasOwnership('external_library_requests')?' AND h.school_id=c.school_id':'';
        $q->selectRaw("CASE WHEN c.status='beschikbaar' AND EXISTS (SELECT 1 FROM external_library_requests h WHERE h.reserved_copy_id=c.id AND h.request_type='reserve' AND h.status='approved' AND h.reserved_until>=?".$holdScope.") THEN 'gereserveerd' ELSE c.status END AS actual_status",[now('Europe/Brussels')->toDateString()]);
        }
        $columns=$this->sortColumns($titles);
        $column=$filters['sort_column']??'title';
        $direction=$filters['sort_direction']??'asc';
        if ($column==='qr' && !$titles) $q->orderByRaw('CASE WHEN c.qr_printed_at IS NULL THEN 0 ELSE 1 END '.$direction);
        else $q->orderBy($columns[$column]??'b.title',$direction);
        if ($column!=='title') $q->orderBy('b.title');
        $q->orderBy('b.id');
        if (!$titles) $q->orderBy('c.id');
        return $q;
    }

    public function index(Request $request, LibraryAccess $access): View
    {
        $access->requirePermission($request,'bibliotheek.stock.export');
        $filters=$this->filters($request);
        $options=[];
        foreach (['category','authors'] as $field) {
            $options[$field]=\App\Services\SchoolData::table('library_books')->whereNotNull($field)->where($field,'<>','')->distinct()->orderBy($field)->pluck($field);
        }
        $options['location']=\App\Services\SchoolData::table('library_copies')->whereNotNull('shelf_location')->whereRaw("TRIM(shelf_location) <> ''")->distinct()->orderBy('shelf_location')->pluck('shelf_location');
        $base=$this->rows($filters);
        $counts=['copies'=>(clone $base)->count(),'titles'=>(clone $base)->distinct()->count('b.id')];
        $preview=$this->listing($filters)->limit(25)->get();
        return view('bibliotheek.books.export',compact('filters','options','counts','preview'));
    }

    public function download(Request $request, LibraryAccess $access): StreamedResponse
    {
        $access->requirePermission($request,'bibliotheek.stock.export');
        $filters=$this->filters($request);
        $titles=($filters['mode']??'copies')==='titles';
        $query=$this->listing($filters);
        $stem='bibliotheek-'.($titles?'titels':'exemplaren').'-'.now('Europe/Brussels')->format('Y-m-d');
        if (($filters['format']??'xlsx')==='xlsx') {
            if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
                return response()->streamDownload(function(){echo 'Excel-export is nog niet geïnstalleerd. Gebruik voorlopig CSV.';},'excel-export-niet-beschikbaar.txt',['Content-Type'=>'text/plain; charset=UTF-8']);
            }
            $workbook=new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $overview=$workbook->getActiveSheet()->setTitle('Overzicht');
            $sheet=$workbook->createSheet()->setTitle($titles?'Boektitels':'Exemplaren');
            $headers=array_merge(['Titel','Auteur(s)','ISBN','Genre','Uitgever','Uitgave'],$titles?['Aantal passende exemplaren','Reklocaties']:['Barcode','Reklocatie','Staat','Status','QR-etiket bevestigd','Registratiedatum']);
            $write=function($target,int $line,array $cells){
                foreach($cells as $i=>$value){
                    $address=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i+1).$line;
                    if(is_int($value)) $target->setCellValueExplicit($address,$value,\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);
                    else $target->setCellValueExplicit($address,(string)($value??''),\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
            };
            $write($sheet,1,$headers);
            $line=2;$copyCount=0;$bookIds=[];
            foreach($query->cursor() as $row){
                $cells=[$row->title,$row->authors,$row->isbn,$row->category,$row->publisher,$row->published_year];
                $cells=array_merge($cells,$titles?[(int)$row->copies_count,$row->locations]:[$row->barcode,$row->shelf_location,$row->condition,$row->actual_status,$row->qr_printed_at?'Ja':'Nee',$row->created_at]);
                $write($sheet,$line++,$cells);
                $copyCount+=$titles?(int)$row->copies_count:1;
                $bookIds[$row->book_id]=true;
            }
            $last=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
            $sheet->setAutoFilter('A1:'.$last.max(1,$line-1));
            $sheet->freezePane('A2');
            $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(1,1);
            $sheet->getPageSetup()->setPrintArea('A1:'.$last.max(1,$line-1));
            $widths=$titles?[48,30,18,24,24,16,22,44]:[48,30,18,24,24,16,23,32,16,20,22,23];
            foreach($widths as $i=>$width) $sheet->getColumnDimensionByColumn($i+1)->setWidth($width);
            $sheet->getStyle('A1:'.$last.max(1,$line-1))->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP)->setWrapText(true);
            $styleHeader=function($target,$range){
                $target->getStyle($range)->applyFromArray(['font'=>['bold'=>true,'color'=>['rgb'=>'FFFFFF']],'fill'=>['fillType'=>\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,'startColor'=>['rgb'=>'173B60']],'alignment'=>['wrapText'=>true]]);
                $target->getRowDimension(1)->setRowHeight(30);
            };
            $styleHeader($sheet,'A1:'.$last.'1');
            $write($overview,1,['Bibliotheek – exportoverzicht','Waarde']);
            $write($overview,2,['Exportdatum',now('Europe/Brussels')->format('d/m/Y H:i')]);
            $write($overview,3,['Unieke boektitels',count($bookIds)]);
            $write($overview,4,['Fysieke exemplaren',$copyCount]);
            $write($overview,5,['Type lijst',$titles?'Per unieke boektitel':'Per fysiek exemplaar']);
            $labels=['q'=>'Zoekterm','category'=>'Genre','authors'=>'Auteur(s)','location'=>'Reklocatie','condition'=>'Staat','availability'=>'Beschikbaarheid','qr'=>'QR-etiket','from'=>'Vanaf','to'=>'Tot en met','sort_column'=>'Sorteren op','sort_direction'=>'Sorteervolgorde'];
            $values=['__missing__'=>'Geen locatie ingevuld','available'=>'Beschikbaar','unavailable'=>'Niet beschikbaar','confirmed'=>'Bevestigd','pending'=>'Nog niet bevestigd','title'=>'Titel A–Z','title_desc'=>'Titel Z–A','author'=>'Auteur A–Z','location'=>'Reklocatie','recent'=>'Laatst geregistreerd'];
            $n=6;
            foreach($labels as $key=>$label){
                $value=$filters[$key]??'';
                if($key==='sort_column') $value=['title'=>'Titel','author'=>'Auteur(s)','isbn'=>'ISBN','category'=>'Genre','publisher'=>'Uitgever','year'=>'Uitgavejaar','count'=>'Aantal exemplaren','location'=>'Reklocatie','barcode'=>'Barcode','condition'=>'Staat','status'=>'Status','qr'=>'QR bevestigd','registration'=>'Registratiedatum'][$value]??'Titel';
                elseif($key==='sort_direction') $value=$value==='desc'?'Aflopend':'Oplopend';
                elseif(in_array($key,['location','availability','qr'],true)) $value=$values[$value]??$value;
                $write($overview,$n++,[$label,$value===''?'Alle':$value]);
            }
            $styleHeader($overview,'A1:B1');
            $overview->getColumnDimension('A')->setWidth(32);
            $overview->getColumnDimension('B')->setWidth(65);
            $overview->getStyle('A1:B'.($n-1))->getAlignment()->setWrapText(true);
            $overview->freezePane('A2');
            $workbook->setActiveSheetIndex(1);
            return response()->streamDownload(function()use($workbook){
                try { (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($workbook))->save('php://output'); }
                finally { $workbook->disconnectWorksheets(); }
            },$stem.'.xlsx',['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Cache-Control'=>'private, no-store']);
        }
        $filename=$stem.'.csv';
        return response()->streamDownload(function()use($query,$titles){
            $out=fopen('php://output','w');
            fwrite($out,"\xEF\xBB\xBF");
            $common=['Titel','Auteur(s)','ISBN','Genre','Uitgever','Uitgave'];
            fputcsv($out,array_merge($common,$titles?['Aantal passende exemplaren','Reklocaties']:['Barcode','Reklocatie','Staat','Status','QR-etiket bevestigd','Registratiedatum']),';','"','');
            foreach($query->cursor() as $row){
                $cells=[$row->title,$row->authors,$row->isbn,$row->category,$row->publisher,$row->published_year];
                $cells=array_merge($cells,$titles?[$row->copies_count,$row->locations]:[$row->barcode,$row->shelf_location,$row->condition,$row->actual_status,$row->qr_printed_at?'Ja':'Nee',$row->created_at]);
                $cells=array_map(function($value){
                    $value=(string)($value??'');
                    return preg_match('/^[\s]*[=+@\-]|^[\t\r\n]/u',$value)?"'".$value:$value;
                },$cells);
                fputcsv($out,$cells,';','"','');
            }
            fclose($out);
        },$filename,['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
    }
}
