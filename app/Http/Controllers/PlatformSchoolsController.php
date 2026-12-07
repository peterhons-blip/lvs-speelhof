<?php

namespace App\Http\Controllers;

use App\Services\LibraryAccess;
use App\Services\SchoolContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PlatformSchoolsController extends Controller
{
    public function index(Request $request,LibraryAccess $access)
    {
        abort_unless(!$request->session()->has('portal_preview')
            && $access->role($request)==='ict_coordinator'
            && SchoolContext::mayManagePlatform($access->staffId($request)??0),403);
        $schools=DB::table('scholen')->select('id','schoolnaam','instellingsnummer')->orderBy('schoolnaam')->get();
        return response()->view('platform.schools',compact('schools'))->header('Cache-Control','private, no-store');
    }
}
