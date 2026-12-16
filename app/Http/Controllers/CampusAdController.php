<?php
namespace App\Http\Controllers;
use App\Services\LibraryAccess;
use Illuminate\Http\Request;

/** Compatibility for links to the former separate campus page. */
final class CampusAdController extends Controller
{
    public function index(Request $request,LibraryAccess $access) { return app(AdStudentController::class)->index($request,$access); }
    public function save(Request $request,LibraryAccess $access) { $request->merge(['ad_tab'=>'connection']); return app(AdStudentController::class)->save($request,$access); }
    public function test(Request $request,LibraryAccess $access) {
        return $request->validate(['action'=>'required|in:connection,preview'])['action']==='connection'
            ? app(AdStudentController::class)->connection($request,$access):app(AdStudentController::class)->preview($request,$access);
    }
}
