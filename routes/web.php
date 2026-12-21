<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LeerlingenController;
use App\Http\Controllers\MeldingController;
use App\Http\Controllers\Auth\SmartschoolController;
use App\Http\Middleware\EnsureSmartschoolAuthenticated;



// ===== Publiek / SSO =====
Route::get('/', [\App\Http\Controllers\DashboardController::class, 'index'])->name('home');   // <— publieke landing page

Route::get('/school-logo.png',[\App\Http\Controllers\SchoolBrandController::class,'logo'])->name('school.brand.logo');
Route::get('/login', [SmartschoolController::class, 'redirect'])->name('login');
Route::get('/auth/smartschool/callback', [SmartschoolController::class, 'callback'])->name('smartschool.callback');
Route::get('/logout', [SmartschoolController::class, 'logout'])->name('logout');
Route::get('/scholen-kiezen',[\App\Http\Controllers\Auth\CentralSchoolController::class,'index'])->name('central.schools.index');
Route::get('/s/{slug}/login',[\App\Http\Controllers\Auth\CentralSchoolController::class,'schoolLogin'])->where('slug','[a-z0-9-]{1,80}')->name('central.school.login');
Route::get('/s/{slug}/logo.png',[\App\Http\Controllers\Auth\CentralSchoolController::class,'schoolLogo'])->where('slug','[a-z0-9-]{1,80}')->name('central.school.logo');
Route::post('/scholen-kiezen/{school}',[\App\Http\Controllers\Auth\CentralSchoolController::class,'select'])->whereNumber('school')->middleware('throttle:30,1')->name('central.schools.select');
Route::get('/scholen-kiezen/test-login',function(\Illuminate\Http\Request $request){
    abort_unless(\App\Services\CentralSchoolSession::enabled() && \App\Services\LocalSchoolDemo::enabled(),404);
    return \App\Services\LocalSchoolDemo::login($request);
})->name('central.demo.login');

Route::get('/mijn-portaal', [\App\Http\Controllers\ExternalPortalController::class,'index'])->name('external.dashboard');
Route::post('/mijn-portaal/aanvragen', [\App\Http\Controllers\ExternalLibraryWorkflowController::class,'submit'])->name('external.requests.submit')->middleware('throttle:20,1');
// Read-only progress capability: signed URL issued only by the authorized AD page.
Route::get('/beheer/active-directory/bulk-voortgang',[\App\Http\Controllers\AdStudentController::class,'batchProgress'])
    ->withoutMiddleware('web')->middleware(['signed','throttle:60,1'])->name('beheer.ad.batchProgress');
// ===== Protected (na SSO) =====
Route::middleware([EnsureSmartschoolAuthenticated::class, \App\Http\Middleware\RecordManagementActivity::class])->group(function () {
    Route::match(['get','post'],'/platform/scholen/accounts',[\App\Http\Controllers\PlatformSchoolsController::class,'staffLinks'])
        ->middleware('throttle:30,1')->name('platform.schools.accounts');
    Route::get('/platform/scholen',[\App\Http\Controllers\PlatformSchoolsController::class,'index'])->name('platform.schools.index');
    Route::get('/platform/beheerders',[\App\Http\Controllers\PlatformAdministratorsController::class,'index'])->name('platform.admins.index');
    Route::post('/platform/beheerders',[\App\Http\Controllers\PlatformAdministratorsController::class,'update'])->middleware('throttle:10,1,platform-admins:')->name('platform.admins.update');
    Route::post('/platform/scholen/standaard',[\App\Http\Controllers\PlatformSchoolsController::class,'updateDefaultSchool'])->middleware('throttle:10,1')->name('platform.schools.default');
    Route::post('/platform/scholen/{school}/ict',[ \App\Http\Controllers\PlatformSchoolsController::class,'administrators'])
        ->whereNumber('school')->middleware('throttle:12,1,campus-ict:')->name('platform.schools.ict');
    Route::post('/platform/scholen/{school}/status',[\App\Http\Controllers\PlatformSchoolsController::class,'stage'])
        ->whereNumber('school')->middleware('throttle:10,1,school-stage:')->name('platform.schools.stage');
    Route::get('/platform/scholen/nieuw',[\App\Http\Controllers\PlatformSchoolsController::class,'create'])->name('platform.schools.create');
    Route::post('/platform/scholen',[\App\Http\Controllers\PlatformSchoolsController::class,'store'])->middleware('throttle:5,1')->name('platform.schools.store');
    Route::post('/platform/scholen/{school}/koppeling/{kind}/test',[\App\Http\Controllers\PlatformSchoolsController::class,'testConnection'])
        ->whereNumber('school')->whereIn('kind',['smartschool','smtp'])->middleware('throttle:5,1,school-connection-test')->name('platform.connections.test');
    Route::match(['get','post'],'/platform/scholen/{school}/koppeling/{kind}',[\App\Http\Controllers\PlatformSchoolsController::class,'connections'])
        ->whereNumber('school')->whereIn('kind',['smartschool','smtp'])->middleware('throttle:30,1,school-connection-form')->name('platform.connections');
    Route::get('/platform/scholen/{school}/instellen',[\App\Http\Controllers\PlatformSchoolsController::class,'edit'])->whereNumber('school')->name('platform.schools.edit');
    Route::post('/platform/scholen/{school}/instellen',[\App\Http\Controllers\PlatformSchoolsController::class,'update'])->whereNumber('school')->middleware('throttle:10,1')->name('platform.schools.update');
    Route::post('/platform/scholen/{school}/smartschool-opvraag',[\App\Http\Controllers\PlatformSchoolsController::class,'discoverSmartschool'])->whereNumber('school')->middleware('throttle:5,1')->name('platform.schools.discover');
    Route::match(['get','post'],'/platform/scholen/{school}/personeelsgroepen',[\App\Http\Controllers\PlatformSchoolsController::class,'staffGroups'])->whereNumber('school')->middleware('throttle:20,1')->name('platform.schools.staff-groups');
    Route::post('/platform/scholen/{school}/taken',[\App\Http\Controllers\PlatformSchoolsController::class,'updateTasks'])->whereNumber('school')->middleware('throttle:10,1')->name('platform.schools.tasks.update');
    Route::post('/platform/scholen/{school}/rapportage',[\App\Http\Controllers\PlatformSchoolsController::class,'reportSettings'])->whereNumber('school')->middleware('throttle:10,1,nightly-report:')->name('platform.schools.report');
    Route::get('/platform/scholen/{school}/logo',[\App\Http\Controllers\PlatformSchoolsController::class,'logo'])->whereNumber('school')->name('platform.schools.logo');
    Route::post('/platform/scholen/{school}/logo',[\App\Http\Controllers\PlatformSchoolsController::class,'uploadLogo'])->whereNumber('school')->middleware('throttle:10,1')->name('platform.schools.logo.upload');
    Route::prefix('ema')->name('ema.')->group(function () {
        Route::get('/', [\App\Http\Controllers\EmaController::class,'index'])->name('index');
        Route::get('/kalender', [\App\Http\Controllers\EmaController::class,'calendar'])->name('calendar');
        Route::get('/nieuw', [\App\Http\Controllers\EmaController::class,'create'])->name('create');
        Route::post('/nieuw', [\App\Http\Controllers\EmaController::class,'store'])->middleware('throttle:20,1')->name('store');
        Route::get('/instellingen', [\App\Http\Controllers\EmaSettingsController::class,'index'])->name('settings');
        Route::post('/instellingen', [\App\Http\Controllers\EmaSettingsController::class,'update'])->name('settings.save');
        Route::post('/instellingen/nummering', [\App\Http\Controllers\EmaSettingsController::class,'saveNumbering'])->middleware('throttle:10,1')->name('settings.numbering');
        Route::post('/{id}/nummer', [\App\Http\Controllers\EmaController::class,'assignNumber'])->whereNumber('id')->middleware('throttle:10,1')->name('number.assign');
        Route::get('/berichtsjablonen', [\App\Http\Controllers\EmaSettingsController::class,'templates'])->name('templates');
        Route::post('/berichtsjablonen', [\App\Http\Controllers\EmaSettingsController::class,'saveTemplate'])->name('templates.save');
        Route::get('/berichten', [\App\Http\Controllers\EmaSettingsController::class,'notifications'])->name('notifications');
        Route::post('/berichten/{notification}/opnieuw', [\App\Http\Controllers\EmaSettingsController::class,'retry'])->whereNumber('notification')->middleware('throttle:10,1')->name('notifications.retry');
        Route::get('/{id}', [\App\Http\Controllers\EmaController::class,'show'])->whereNumber('id')->name('show');
        Route::get('/{id}/bewerken', [\App\Http\Controllers\EmaController::class,'edit'])->whereNumber('id')->name('edit');
        Route::put('/{id}', [\App\Http\Controllers\EmaController::class,'update'])->whereNumber('id')->middleware('throttle:20,1')->name('update');
        Route::post('/{id}/beslissing', [\App\Http\Controllers\EmaController::class,'decide'])->whereNumber('id')->middleware('throttle:20,1')->name('decide');
        Route::post('/{id}/interne-opmerking', [\App\Http\Controllers\EmaController::class,'internalNote'])->whereNumber('id')->middleware('throttle:20,1')->name('note');
        Route::post('/{id}/financien', [\App\Http\Controllers\EmaController::class,'finance'])->whereNumber('id')->middleware('throttle:20,1')->name('finance');
        Route::post('/{id}/vervang-beoordelaar', [\App\Http\Controllers\EmaController::class,'reassignReview'])->whereNumber('id')->middleware('throttle:10,1')->name('review.reassign');
        Route::post('/{id}/inplannen', [\App\Http\Controllers\EmaController::class,'plan'])->whereNumber('id')->name('plan');
        Route::post('/{id}/annuleren', [\App\Http\Controllers\EmaController::class,'cancel'])->whereNumber('id')->name('cancel');
        Route::get('/{id}/document', [\App\Http\Controllers\EmaController::class,'document'])->whereNumber('id')->name('document');
        Route::post('/{id}/bijlagen', [\App\Http\Controllers\EmaController::class,'upload'])->whereNumber('id')->middleware('throttle:15,1')->name('attachments.upload');
        Route::get('/{id}/bijlagen/{attachment}', [\App\Http\Controllers\EmaController::class,'download'])->whereNumber(['id','attachment'])->name('attachments.download');
        Route::delete('/{id}/bijlagen/{attachment}', [\App\Http\Controllers\EmaController::class,'removeAttachment'])->whereNumber(['id','attachment'])->name('attachments.remove');
    });
    Route::get('/logs', [\App\Http\Controllers\PortalLogsController::class,'index'])->name('logs.index');
    Route::get('/logs/{section}', [\App\Http\Controllers\PortalLogsController::class,'show'])->whereIn('section',['aanmeldingen','beheer','email','smartschool','synchronisaties','taken','systeemfouten','bibliotheek','nieuwe-accounts'])->name('logs.show');
    Route::get('/mijn-bibliotheek', [\App\Http\Controllers\ExternalPortalController::class,'staff'])->name('personal-library.index');
    Route::post('/mijn-bibliotheek/aanvragen', [\App\Http\Controllers\ExternalLibraryWorkflowController::class,'submitStaff'])->middleware('throttle:20,1')->name('personal-library.submit');
    Route::post('/beheer/preview/{staff}', [\App\Http\Controllers\PortalPreviewController::class,'start'])->whereNumber('staff')->name('portal-preview.start');
    Route::post('/beheer/preview-external/{role}/{student}', [\App\Http\Controllers\PortalPreviewController::class,'startExternal'])->whereNumber('student')->name('portal-preview.external');
    Route::get('/bibliotheek/aanvragen', [\App\Http\Controllers\ExternalLibraryWorkflowController::class,'index'])->name('bibliotheek.requests.index');
    Route::post('/bibliotheek/aanvragen/{id}/annuleren', [\App\Http\Controllers\ExternalLibraryWorkflowController::class,'cancel'])->whereNumber('id')->name('bibliotheek.requests.cancel');
    Route::post('/bibliotheek/aanvragen/{id}', [\App\Http\Controllers\ExternalLibraryWorkflowController::class,'decide'])->whereNumber('id')->name('bibliotheek.requests.decide');
    Route::get('/lvs/instellingen/meldingssoorten', [\App\Http\Controllers\IncidentReleaseController::class,'index'])->middleware(\App\Http\Middleware\RequirePortalPermission::class.':lvs.taxonomy.manage')->name('beheer.incident-release.index');
    Route::post('/beheer/meldingsvrijgave', [\App\Http\Controllers\IncidentReleaseController::class,'save'])->middleware(\App\Http\Middleware\RequirePortalPermission::class.':lvs.taxonomy.manage')->name('beheer.incident-release.save');
    Route::post('/beheer/preview-stop', [\App\Http\Controllers\PortalPreviewController::class,'stop'])->name('portal-preview.stop');
    // Bibliotheek: voorlopig alleen de afgeschermde startpagina.
    Route::middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.view')->group(function () {
    Route::view('/bibliotheek', 'bibliotheek.index')->name('bibliotheek.index')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.view');

    Route::get('/bibliotheek/smartschool-berichten', [\App\Http\Controllers\LibraryMessageController::class, 'index'])
        ->name('bibliotheek.messages.index')
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.messages.manage');
    Route::post('/bibliotheek/smartschool-berichten', [\App\Http\Controllers\LibraryMessageController::class, 'update'])
        ->name('bibliotheek.messages.update')
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.messages.manage');
    Route::get('/bibliotheek/rapportages', [\App\Http\Controllers\LibraryReportController::class, 'index'])
        ->name('bibliotheek.reports.index')
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.reports.view');
    Route::get('/bibliotheek/rapportages/voorraad-export', [\App\Http\Controllers\LibraryReportController::class,'exportStock'])->name('bibliotheek.reports.stock')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.stock.export');
    Route::get('/bibliotheek/rapportages/export', [\App\Http\Controllers\LibraryReportController::class, 'export'])
        ->name('bibliotheek.reports.export')
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.reports.export');
    Route::prefix('bibliotheek/uitleningen')->name('bibliotheek.loans.')->group(function () {
        Route::get('/opvolging-beleid', [\App\Http\Controllers\LibraryEscalationController::class, 'index'])
            ->name('escalations.index')
            ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.escalations.view');
        Route::post('/opvolging-beleid/{escalation}/afhandelen', [\App\Http\Controllers\LibraryEscalationController::class, 'resolve'])
            ->whereNumber('escalation')->name('escalations.resolve')
            ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.escalations.resolve');
        Route::get('/', [\App\Http\Controllers\LibraryLoanController::class, 'index'])->name('index')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.loans.view');
        Route::post('/bulk',[\App\Http\Controllers\LibraryLoanController::class,'bulk'])->name('bulk')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.loans.bulk');
        Route::post('/{loan}/pauze',[\App\Http\Controllers\LibraryLoanController::class,'pause'])->whereNumber('loan')->name('pause')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.reminders.pause');
        Route::get('/nieuw', [\App\Http\Controllers\LibraryLoanController::class, 'create'])->name('create')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.loans.create');
        Route::post('/nieuw', [\App\Http\Controllers\LibraryLoanController::class, 'store'])->name('store')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.loans.create');
        Route::get('/inleverdatum-preview', [\App\Http\Controllers\LibraryLoanController::class, 'duePreview'])->name('due-preview')->middleware(['throttle:120,1', \App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.loans.create']);
        Route::get('/leerling-scan', [\App\Http\Controllers\LibraryLoanController::class, 'lookupStudent'])->middleware(['throttle:60,1', \App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.loans.create'])->name('student-scan');
        Route::get('/exemplaar-scan', [\App\Http\Controllers\LibraryLoanController::class, 'lookupCopy'])->middleware(['throttle:90,1', \App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.loans.create'])->name('copy-scan');
        Route::get('/boeken-zoeken', [\App\Http\Controllers\LibraryLoanController::class, 'searchBooks'])
            ->middleware(['throttle:60,1', \App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.loans.create'])
            ->name('books-search');
        Route::get('/boeken/{book}/beschikbare-exemplaren', [\App\Http\Controllers\LibraryLoanController::class, 'availableCopies'])
            ->whereNumber('book')
            ->middleware(['throttle:60,1', \App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.loans.create'])
            ->name('available-copies');
        Route::post('/inleveren-met-barcode', [\App\Http\Controllers\LibraryLoanController::class, 'returnByBarcode'])->name('return-barcode')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.loans.return');
        Route::get('/leerlingen-zoeken', [\App\Http\Controllers\LibraryLoanController::class, 'students'])->middleware('throttle:40,1')->name('students')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.loans.create');
        Route::get('/personeel-zoeken', [\App\Http\Controllers\LibraryLoanController::class, 'staff'])
            ->middleware(['throttle:40,1', \App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.loans.create'])
            ->name('staff');
        Route::get('/instellingen', [\App\Http\Controllers\LibraryLoanController::class, 'settings'])->name('settings')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.settings.manage');
        Route::post('/instellingen', [\App\Http\Controllers\LibraryLoanController::class, 'saveSettings'])->name('settings.save')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.settings.manage');
        Route::get('/{loan}/herinneringen', [\App\Http\Controllers\LibraryLoanController::class, 'editReminders'])->whereNumber('loan')->name('reminders.edit')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.reminders.edit');
        Route::put('/{loan}/herinneringen', [\App\Http\Controllers\LibraryLoanController::class, 'updateReminders'])->whereNumber('loan')->name('reminders.update')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.reminders.edit');
        Route::post('/{loan}/herinnering-versturen', [\App\Http\Controllers\LibraryLoanController::class, 'sendManualReminder'])
            ->whereNumber('loan')->name('reminders.send')
            ->middleware(['throttle:10,1', \App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.reminders.send']);
        Route::post('/{loan}/inleveren', [\App\Http\Controllers\LibraryLoanController::class, 'returnLoan'])->whereNumber('loan')->name('return')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.loans.return');
        Route::post('/{loan}/verlengen', [\App\Http\Controllers\LibraryLoanController::class, 'extend'])->whereNumber('loan')->name('extend')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.loans.extend');
    });

    Route::prefix('bibliotheek/boeken')->name('bibliotheek.books.')->group(function () {
        Route::get('/export', [\App\Http\Controllers\LibraryCatalogExportController::class,'index'])->name('export')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.stock.export');
        Route::get('/export/download', [\App\Http\Controllers\LibraryCatalogExportController::class,'download'])->name('export.download')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.stock.export');
        Route::get('/', [\App\Http\Controllers\LibraryBookController::class, 'index'])->name('index')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.books.view');
        Route::get('/nieuw', [\App\Http\Controllers\LibraryBookController::class, 'create'])->name('create')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.books.create');
        Route::get('/qr-labels', [\App\Http\Controllers\LibraryBookController::class, 'qrLabels'])
            ->name('qr-labels')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.qr.view');
        Route::post('/qr-labels/status', [\App\Http\Controllers\LibraryBookController::class, 'confirmQrPrinted'])
            ->name('qr-status')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.qr.track');
        Route::post('/qr-labels/generated', [\App\Http\Controllers\LibraryBookController::class, 'recordQrGenerated'])
            ->name('qr-generated')->middleware(['throttle:30,1', \App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.qr.track']);
        Route::get('/opzoekdienst-test', [\App\Http\Controllers\LibraryBookController::class, 'lookupDiagnostics'])
            ->middleware('throttle:6,1')
            ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.lookup.diagnostics')
            ->name('lookup-diagnostics');
        Route::get('/isbn-opzoeken', [\App\Http\Controllers\LibraryBookController::class, 'lookup'])->middleware('throttle:30,1')->name('lookup')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.lookup.use');
        Route::get('/zoeken-op-naam', [\App\Http\Controllers\LibraryBookController::class, 'searchExternal'])->middleware('throttle:20,1')->name('search-external')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.lookup.use');
        Route::get('/edities', [\App\Http\Controllers\LibraryBookController::class, 'editions'])->middleware('throttle:30,1')->name('editions')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.lookup.use');
        Route::get('/werkbeschrijving', [\App\Http\Controllers\LibraryBookController::class, 'workDetails'])->middleware('throttle:30,1')->name('work-details')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.lookup.use');
        Route::get('/importhistoriek', [\App\Http\Controllers\LibraryImportController::class, 'history'])->name('import.history')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.import.history');
        Route::get('/importeren', [\App\Http\Controllers\LibraryImportController::class, 'create'])->name('import.create')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.import.manage');
        Route::post('/importeren', [\App\Http\Controllers\LibraryImportController::class, 'store'])->name('import.store')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.import.manage');
        Route::get('/importeren/{batch}', [\App\Http\Controllers\LibraryImportController::class, 'show'])->whereNumber('batch')->name('import.show')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.import.history');
        Route::get('/importeren/{batch}/status', [\App\Http\Controllers\LibraryImportController::class, 'status'])->whereNumber('batch')->name('import.status')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.import.history');
        Route::post('/importeren/{batch}/stop', [\App\Http\Controllers\LibraryImportController::class, 'stop'])
            ->whereNumber('batch')->name('import.stop')
            ->middleware([\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.import.stop', 'throttle:10,1']);
        Route::get('/{book}/bewerken', [\App\Http\Controllers\LibraryBookController::class, 'edit'])->whereNumber('book')->name('edit')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.books.edit');
        Route::put('/{book}', [\App\Http\Controllers\LibraryBookController::class, 'update'])->whereNumber('book')->name('update')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.books.edit');
        Route::delete('/{book}', [\App\Http\Controllers\LibraryBookController::class, 'destroy'])->whereNumber('book')->name('destroy')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.books.delete');
        Route::post('/', [\App\Http\Controllers\LibraryBookController::class, 'store'])->name('store')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.books.create');
        Route::get('/{book}', [\App\Http\Controllers\LibraryBookController::class, 'show'])->whereNumber('book')->name('show')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.books.view');
        Route::post('/{book}/exemplaren/{copy}/status',[\App\Http\Controllers\LibraryBookController::class,'copyStatus'])->whereNumber(['book','copy'])->name('copies.status')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.copies.status');
        Route::post('/{book}/exemplaren', [\App\Http\Controllers\LibraryBookController::class, 'addCopy'])->whereNumber('book')->name('copies.store')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.copies.create');
        Route::get('/{book}/exemplaren/{copy}/bewerken', [\App\Http\Controllers\LibraryBookController::class, 'editCopy'])->whereNumber(['book', 'copy'])->name('copies.edit')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.copies.edit');
        Route::put('/{book}/exemplaren/{copy}', [\App\Http\Controllers\LibraryBookController::class, 'updateCopy'])->whereNumber(['book', 'copy'])->name('copies.update')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.copies.edit');
        Route::delete('/{book}/exemplaren/{copy}', [\App\Http\Controllers\LibraryBookController::class, 'destroyCopy'])->whereNumber(['book', 'copy'])->name('copies.destroy')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':bibliotheek.copies.delete');

    });

    });

    Route::get('/beheer/smartschool-test/ontvangers', [\App\Http\Controllers\SmartschoolTestMessageController::class, 'recipients'])
        ->middleware([\App\Http\Middleware\RequirePortalPermission::class.':beheer.smartschool_test.send', 'throttle:45,1,smartschool-test-recipients:'])
        ->name('beheer.smartschool-test.recipients');

    Route::get('/beheer/verzonden-items', [\App\Http\Controllers\SentItemsController::class, 'index'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.sent_items.view')
        ->name('beheer.sent-items.index');
    Route::get('/beheer/verjaardagsberichten', [\App\Http\Controllers\BirthdaySettingsController::class, 'index'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.birthdays.manage')
        ->name('beheer.birthdays.index');
    Route::post('/beheer/verjaardagsberichten', [\App\Http\Controllers\BirthdaySettingsController::class, 'update'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.birthdays.manage')
        ->name('beheer.birthdays.update');
    Route::post('/beheer/verjaardagsberichten/coaccounts', [\App\Http\Controllers\BirthdaySettingsController::class, 'updatePrivacy'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.birthdays.privacy')
        ->name('beheer.birthdays.privacy.update');
    Route::post('/beheer/verjaardagsberichten/vandaag-18', [\App\Http\Controllers\BirthdaySettingsController::class, 'updateAdult'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.birthdays.adult')
        ->name('beheer.birthdays.adult.update');
    Route::post('/beheer/verjaardagsberichten/waarschuwing-18', [\App\Http\Controllers\BirthdaySettingsController::class, 'updateWarning'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.birthdays.warning')
        ->name('beheer.birthdays.warning.update');
    Route::post('/beheer/verjaardagsberichten/overzicht-18', [\App\Http\Controllers\BirthdaySettingsController::class, 'updateOverviewRecipients'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.birthdays.recipients')
        ->name('beheer.birthdays.overview.update');
    Route::prefix('beheer/schoolkalender')->name('beheer.school-calendar.')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.permissions.manage')->group(function () {
        Route::get('/', [\App\Http\Controllers\SchoolCalendarController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\SchoolCalendarController::class, 'store'])->name('store');
        Route::post('/import', [\App\Http\Controllers\SchoolCalendarController::class, 'import'])->name('import');
        Route::delete('/{closure}', [\App\Http\Controllers\SchoolCalendarController::class, 'destroy'])->whereNumber('closure')->name('destroy');
    });
    Route::get('/beheer/co-accounts', [\App\Http\Controllers\CoAccountController::class, 'index'])->name('beheer.coaccounts.index');
    Route::get('/beheer/co-accounts/sjabloon', [\App\Http\Controllers\CoAccountController::class, 'template'])->name('beheer.coaccounts.template');
    Route::post('/beheer/co-accounts/sjabloon', [\App\Http\Controllers\CoAccountController::class, 'saveTemplate'])->name('beheer.coaccounts.template.save');
    Route::post('/beheer/co-accounts/{student}/herstelmail/{account}', [\App\Http\Controllers\CoAccountController::class, 'sendRecovery'])->whereNumber('student')->where('account','[1-6]')->middleware('throttle:5,1')->name('beheer.coaccounts.recovery');
    Route::post('/beheer/co-accounts/{student}/nieuw/{account}', [\App\Http\Controllers\CoAccountController::class, 'store'])->whereNumber('student')->where('account','[1-6]')->middleware('throttle:5,1')->name('beheer.coaccounts.store');
    Route::post('/beheer/co-accounts/{student}/email/{account}', [\App\Http\Controllers\CoAccountController::class, 'updateEmail'])->whereNumber('student')->where('account','[1-6]')->middleware('throttle:5,1')->name('beheer.coaccounts.email');
    Route::post('/beheer/co-accounts/{student}/hoofdaccount/wachtwoord', [\App\Http\Controllers\CoAccountController::class, 'resetMainPassword'])->whereNumber('student')->middleware('throttle:5,1,smartschool-main-password:')->name('beheer.coaccounts.main.reset');
    Route::post('/beheer/co-accounts/{student}/reset/{account}', [\App\Http\Controllers\CoAccountController::class, 'resetPassword'])->whereNumber('student')->where('account','[1-6]')->middleware('throttle:5,1')->name('beheer.coaccounts.reset');
    Route::get('/beheer/co-accounts/{student}/nieuw/{account}', [\App\Http\Controllers\CoAccountController::class, 'create'])->whereNumber('student')->where('account','[1-6]')->name('beheer.coaccounts.create');
    Route::get('/beheer/co-accounts/{student}', [\App\Http\Controllers\CoAccountController::class, 'show'])->whereNumber('student')->middleware('throttle:30,1')->name('beheer.coaccounts.show');
    Route::get('/beheer', [\App\Http\Controllers\ManagementDashboardController::class, 'index'])->name('beheer.dashboard');
    Route::get('/beheer/systeemprestaties', [\App\Http\Controllers\SystemPerformanceController::class, 'index'])->name('beheer.performance.index');
    Route::get('/beheer/back-ups', [\App\Http\Controllers\BackupDashboardController::class, 'index'])->name('beheer.backups.index');

    // Handmatige Smartschool-testzending, uitsluitend na ICT-login en expliciete submit.
    Route::get('/beheer/smartschool-test', [\App\Http\Controllers\SmartschoolTestMessageController::class, 'create'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.smartschool_test.send')
        ->name('beheer.smartschool-test.create');
    Route::post('/beheer/smartschool-test', [\App\Http\Controllers\SmartschoolTestMessageController::class, 'send'])
        ->middleware([\App\Http\Middleware\RequirePortalPermission::class.':beheer.smartschool_test.send', 'throttle:5,1,smartschool-test-send:'])
        ->name('beheer.smartschool-test.send');

    // Leerlingensynchronisatie handmatig starten via de wachtrij (alleen ICT-beheer).
    Route::get('/beheer/leerlingensync', [\App\Http\Controllers\SmartschoolStudentSyncController::class, 'index'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.student_sync.manage')
        ->name('beheer.smartschool-sync.index');
    Route::post('/beheer/leerlingensync', [\App\Http\Controllers\SmartschoolStudentSyncController::class, 'start'])
        ->middleware([\App\Http\Middleware\RequirePortalPermission::class.':beheer.student_sync.manage', 'throttle:3,1'])
        ->name('beheer.smartschool-sync.start');

    Route::prefix('beheer/active-directory')->name('beheer.ad.')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.ad.manage')->group(function () {
        Route::get('/',[\App\Http\Controllers\AdStudentController::class,'index'])->name('index');
        Route::get('/campus',[\App\Http\Controllers\CampusAdController::class,'index'])->name('campus');
        Route::post('/campus/instellingen',[\App\Http\Controllers\CampusAdController::class,'save'])->name('campus.save');
        Route::post('/campus/test',[\App\Http\Controllers\CampusAdController::class,'test'])->middleware('throttle:10,1,campus-ad-read:')->name('campus.test');
        Route::post('/instellingen',[\App\Http\Controllers\AdStudentController::class,'save'])->name('save');
        Route::post('/verbindingstest',[\App\Http\Controllers\AdStudentController::class,'connection'])->middleware('throttle:5,1')->name('connection');
        Route::post('/structuur',[\App\Http\Controllers\AdStudentController::class,'structure'])->middleware('throttle:10,1')->name('structure');
        Route::post('/bulk',[\App\Http\Controllers\AdStudentController::class,'batch'])->middleware('throttle:15,1')->name('batch');
        Route::post('/identiteit-ongedaan',[\App\Http\Controllers\AdStudentController::class,'undoIdentity'])->middleware('throttle:5,1')->name('undoIdentity');
        Route::post('/koppelen',[\App\Http\Controllers\AdStudentController::class,'link'])->middleware('throttle:30,1')->name('link');
        Route::get('/leerling/{student}/wachtwoordstatus',[\App\Http\Controllers\AdStudentController::class,'passwordStatus'])->whereNumber('student')->middleware('throttle:30,1,ad-password-status:')->name('passwordStatus');
        Route::post('/handmatig',[\App\Http\Controllers\AdStudentController::class,'manual'])->middleware('throttle:5,1')->name('manual');
        // Reloading a previous POST URL must never repeat an AD action.
        Route::get('/{action}',function(string $action){ return redirect()->route('beheer.ad.index')->with('ad_tab',match($action){'bulk'=>'batch','handmatig'=>'manual','structuur'=>'classes','verbindingstest','instellingen'=>'connection',default=>'overview'}); })->whereIn('action',['preview','bulk','handmatig','koppelen','verbindingstest','instellingen','structuur']);
        Route::post('/onbekende-accounts',[\App\Http\Controllers\AdStudentController::class,'unknownAccounts'])->middleware('throttle:10,1')->name('unknownAccounts');
        Route::post('/uitstroom-koppelen',[\App\Http\Controllers\AdStudentController::class,'departureResolve'])->middleware('throttle:10,1')->name('departureResolve');
        Route::post('/uitstroom-registreren',[\App\Http\Controllers\AdStudentController::class,'departureRegister'])->middleware('throttle:5,1')->name('departureRegister');
        Route::post('/uitstroom',[\App\Http\Controllers\AdStudentController::class,'departureAction'])->middleware('throttle:10,1')->name('departure');
        Route::post('/preview',[\App\Http\Controllers\AdStudentController::class,'preview'])->middleware('throttle:15,1')->name('preview');
    });

    // Personeelssynchronisatie: uitsluitend ICT-beheer, preview als standaard.
    Route::get('/beheer/personeelssync', [\App\Http\Controllers\SmartschoolStaffSyncController::class, 'index'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.staff_sync.manage')
        ->name('beheer.staff-sync.index');
    Route::post('/beheer/personeelssync', [\App\Http\Controllers\SmartschoolStaffSyncController::class, 'start'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.staff_sync.manage')
        ->name('beheer.staff-sync.start');
    Route::post('/beheer/personeelssync/instellingen', [\App\Http\Controllers\SmartschoolStaffSyncController::class, 'settings'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.staff_sync.manage')
        ->name('beheer.staff-sync.settings');

    Route::get('/beheer/personeelssync/groepen', [\App\Http\Controllers\SmartschoolStaffSyncController::class, 'directory'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.staff_sync.manage')
        ->name('beheer.staff-sync.directory');

    // Alle geregistreerde nachtelijke taken en hun loghistoriek, uitsluitend voor ICT-beheer.
    Route::post('/beheer/geplande-taken/uitvoeren',[\App\Http\Controllers\ScheduledTasksController::class,'runNow'])
        ->middleware([\App\Http\Middleware\RequirePortalPermission::class.':beheer.scheduled_tasks.view','throttle:10,1'])
        ->name('beheer.scheduled-tasks.run');
    Route::post('/beheer/geplande-taken/test',[\App\Http\Controllers\ScheduledTasksController::class,'testNightly'])->middleware([\App\Http\Middleware\RequirePortalPermission::class.':beheer.scheduled_tasks.view','throttle:5,1'])->name('beheer.scheduled-tasks.test');
    Route::post('/beheer/geplande-taken/instellingen',[\App\Http\Controllers\ScheduledTasksController::class,'saveNightly'])->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.scheduled_tasks.view')->name('beheer.scheduled-tasks.save-nightly');
    Route::get('/beheer/geplande-taken', [\App\Http\Controllers\ScheduledTasksController::class, 'index'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.scheduled_tasks.view')
        ->name('beheer.scheduled-tasks.index');
    Route::get('/beheer/geplande-taken/{task}/log', [\App\Http\Controllers\ScheduledTasksController::class, 'log'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.scheduled_tasks.logs')
        ->where('task', '[a-z0-9_]+')
        ->name('beheer.scheduled-tasks.log');

    // Leerlingenbeheer: bestaande leerlingen bekijken en beperkte gegevens corrigeren, uitsluitend ICT.
    Route::get('/leerlingfoto/{student}', [\App\Http\Controllers\StudentPhotoController::class,'show'])->whereNumber('student')->name('students.photo');
    Route::post('/beheer/leerlingen/{student}/foto', [\App\Http\Controllers\StudentPhotoController::class,'upload'])->whereNumber('student')->middleware('throttle:20,1')->name('beheer.students.photo.upload');
    Route::get('/beheer/leerlingen/fotos', [\App\Http\Controllers\StudentPhotoController::class,'bulkForm'])->name('beheer.students.photos');
    Route::post('/beheer/leerlingen/fotos', [\App\Http\Controllers\StudentPhotoController::class,'bulkUpload'])->middleware('throttle:5,1')->name('beheer.students.photos.upload');
    Route::get('/beheer/leerlingen', [\App\Http\Controllers\StudentManagementController::class, 'index'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.students.manage')
        ->name('beheer.students.index');
    Route::post('/beheer/leerlingen/bulk', [\App\Http\Controllers\StudentManagementController::class, 'bulkUpdate'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.students.status')
        ->name('beheer.students.bulk');
    Route::get('/beheer/leerlingen/aanmeldbrieven', [\App\Http\Controllers\StudentAccessLetterController::class,'index'])->name('beheer.students.letters');
    Route::get('/beheer/leerlingen/aanmeldbrieven/voorbeeld', [\App\Http\Controllers\StudentAccessLetterController::class,'preview'])->name('beheer.students.letters.preview');
    Route::post('/beheer/leerlingen/aanmeldbrieven', [\App\Http\Controllers\StudentAccessLetterController::class,'save'])->name('beheer.students.letters.save');
    Route::post('/beheer/leerlingen/{student}/aanmeldbrieven', [\App\Http\Controllers\StudentAccessLetterController::class,'issue'])->whereNumber('student')->middleware('throttle:10,1,student-letters:')->name('beheer.students.letters.issue');
    Route::post('/beheer/leerlingen/{student}/aanmeldbrieven/opnieuw', [\App\Http\Controllers\StudentAccessLetterController::class,'reprint'])->whereNumber('student')->middleware('throttle:10,1,student-letters:')->name('beheer.students.letters.reprint');
    Route::post('/beheer/leerlingen/{student}/aanmeldbrieven/overslaan', [\App\Http\Controllers\StudentAccessLetterController::class,'dismiss'])->whereNumber('student')->name('beheer.students.letters.dismiss');
    Route::get('/beheer/leerlingen/{student}', [\App\Http\Controllers\StudentManagementController::class, 'show'])
        ->whereNumber('student')
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.students.manage')
        ->whereNumber('student')->name('beheer.students.show');
    Route::post('/beheer/leerlingen/bulk-rechten', [\App\Http\Controllers\StudentManagementController::class,'bulkRights'])->name('beheer.students.bulk-rights');
    Route::post('/beheer/leerlingen/{student}/portaalrechten', [\App\Http\Controllers\StudentManagementController::class,'savePortalRights'])->whereNumber('student')->name('beheer.students.portal-rights');
    Route::put('/beheer/leerlingen/{student}', [\App\Http\Controllers\StudentManagementController::class, 'update'])
        ->whereNumber('student')
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.students.edit')
        ->name('beheer.students.update');

    // Centraal portaalbeheer: rechten per rol en medewerker (ICT-coordinator heeft standaard alle rechten).
    Route::get('/beheer/klassen/{class}/leerlingen',[\App\Http\Controllers\ClassStaffController::class,'students'])->whereNumber('class')->name('beheer.classes.students');
    Route::get('/beheer/klassen',[\App\Http\Controllers\ClassStaffController::class,'index'])->name('beheer.classes.index');
    Route::post('/beheer/klassen/preview',[\App\Http\Controllers\ClassStaffController::class,'preview'])->middleware('throttle:5,1')->name('beheer.classes.preview');
    Route::post('/beheer/klassen/toepassen',[\App\Http\Controllers\ClassStaffController::class,'apply'])->middleware('throttle:5,1')->name('beheer.classes.apply');
    Route::prefix('beheer')->name('beheer.')->group(function () {
        Route::get('/vakgroepen',[\App\Http\Controllers\SubjectGroupsController::class,'index'])->name('subject-groups.index');
        Route::post('/vakgroepen',[ \App\Http\Controllers\SubjectGroupsController::class,'save'])->middleware('throttle:20,1')->name('subject-groups.save');
        Route::post('/vakgroepen/verantwoordelijken',[\App\Http\Controllers\SubjectGroupsController::class,'assignResponsibleRoles'])->middleware('throttle:10,1')->name('subject-groups.responsibles');
        Route::delete('/vakgroepen',[\App\Http\Controllers\SubjectGroupsController::class,'destroy'])->middleware('throttle:10,1')->name('subject-groups.destroy');
        Route::get('/gebruikers/functies',[\App\Http\Controllers\StaffFunctionsController::class,'index'])->name('staff-functions.index');
        Route::post('/gebruikers/functies',[\App\Http\Controllers\StaffFunctionsController::class,'saveFunction'])->middleware('throttle:20,1')->name('staff-functions.save');
        Route::get('/gebruikers/{staff}/functies',[\App\Http\Controllers\StaffFunctionsController::class,'edit'])->whereNumber('staff')->name('staff-functions.edit');
        Route::put('/gebruikers/{staff}/functies',[\App\Http\Controllers\StaffFunctionsController::class,'savePerson'])->whereNumber('staff')->middleware('throttle:20,1')->name('staff-functions.person.save');
        Route::get('/gebruikers', [\App\Http\Controllers\PortalPermissionsController::class, 'users'])->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.staff.manage')->name('users.index');
        Route::post('/gebruikers/bulk', [\App\Http\Controllers\PortalPermissionsController::class, 'bulkUpdate'])
            ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.staff.manage')
            ->name('users.bulk');
        Route::get('/gebruikers-zoeken', [\App\Http\Controllers\PortalPermissionsController::class, 'searchUsers'])->middleware([\App\Http\Middleware\RequirePortalPermission::class.':beheer.staff.manage', 'throttle:45,1'])->name('users.search');
        Route::post('/gebruikers', [\App\Http\Controllers\PortalPermissionsController::class, 'storeUser'])->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.staff.manage')->name('users.store');
        Route::put('/gebruikers/{staff}', [\App\Http\Controllers\PortalPermissionsController::class, 'updateUser'])->whereNumber('staff')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.staff.manage')->name('users.update');
        Route::patch('/gebruikers/{staff}/aanmelden', [\App\Http\Controllers\PortalPermissionsController::class, 'updateLogin'])->whereNumber('staff')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.staff.manage')->name('users.login');
        Route::get('/rechten/individueel', [\App\Http\Controllers\PortalPermissionsController::class,'individual'])->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.permissions.manage')->name('permissions.individual');
        Route::post('/rechten/individueel/{user}', [\App\Http\Controllers\PortalPermissionsController::class,'saveIndividual'])->whereNumber('user')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.permissions.manage')->name('permissions.individual.save');
        Route::get('/rechten', [\App\Http\Controllers\PortalPermissionsController::class, 'index'])->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.permissions.manage')->name('permissions.index');
        Route::post('/rechten', [\App\Http\Controllers\PortalPermissionsController::class, 'update'])->middleware(\App\Http\Middleware\RequirePortalPermission::class.':beheer.permissions.manage')->name('permissions.update');
    });

    // LVS: all records remain staff-only. Future parent/student access is not active.
    Route::get('/lvs/opvolging', [\App\Http\Controllers\LvsFollowupsController::class, 'index'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':lvs.followups.view')
        ->name('lvs.followups.index');
    Route::post('/lvs/opvolging/{event}/afhandelen', [\App\Http\Controllers\LvsFollowupsController::class, 'resolve'])
        ->whereNumber('event')
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':lvs.followups.resolve')
        ->name('lvs.followups.resolve');
    Route::get('/lvs/instellingen', [\App\Http\Controllers\LvsSettingsController::class, 'index'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':lvs.settings.manage')
        ->name('lvs.settings.index');
    Route::post('/lvs/instellingen', [\App\Http\Controllers\LvsSettingsController::class, 'save'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':lvs.settings.manage')
        ->name('lvs.settings.save');
    Route::post('/lvs/instellingen/{rule}/status', [\App\Http\Controllers\LvsSettingsController::class, 'toggle'])
        ->whereNumber('rule')
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':lvs.settings.manage')
        ->name('lvs.settings.toggle');
    Route::get('/lvs', [\App\Http\Controllers\LvsDashboardController::class, 'index'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':lvs.dashboard.view')
        ->name('lvs.dashboard');
    Route::get('/lvs/zichtbaarheid',[\App\Http\Controllers\LvsVisibilityController::class,'index'])->name('lvs.visibility.index');
    Route::post('/lvs/zichtbaarheid',[\App\Http\Controllers\LvsVisibilityController::class,'save'])->name('lvs.visibility.save');
    Route::get('/lvs/mijn-klassen',[\App\Http\Controllers\MyClassesController::class,'index'])->name('lvs.my-classes.index');
    Route::get('/lvs/mijn-klassen/{class}/leerlingen',[\App\Http\Controllers\MyClassesController::class,'roster'])->whereNumber('class')->name('lvs.my-classes.roster');
    Route::get('/lvs/leerlingen-zoeken',[\App\Http\Controllers\MyClassesController::class,'search'])->middleware('throttle:90,1')->name('lvs.students.search');
    Route::get('/lvs/klassenraad/export', [\App\Http\Controllers\LvsReportsController::class, 'export'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':lvs.reports.export')
        ->name('lvs.reports.export');
    Route::get('/lvs/klassenraad', [\App\Http\Controllers\LvsReportsController::class, 'index'])
        ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':lvs.reports.view')
        ->name('lvs.reports.index');

    Route::prefix('secretariaatsbezoeken')->name('secretariat-visits.')->middleware(\App\Http\Middleware\RequirePortalPermission::class.':lvs.secretariat_visits.manage')->group(function(){
        Route::get('/',[\App\Http\Controllers\AdultSecretariatVisitController::class,'index'])->name('index');
        Route::post('/{visit}/status',[\App\Http\Controllers\AdultSecretariatVisitController::class,'update'])->whereNumber('visit')->name('update');
        Route::post('/leerling/{student}',[\App\Http\Controllers\AdultSecretariatVisitController::class,'register'])->whereNumber('student')->name('register');
    });
    Route::prefix('leerlingen')->name('leerlingen.')->middleware(
        \App\Http\Middleware\RequirePortalPermission::class.':lvs.view'
    )->group(function () {
        Route::get('/', [LeerlingenController::class, 'index'])->name('index');
        Route::get('/verjaardagen', [LeerlingenController::class, 'verjaardagen'])->name('verjaardagen');
        Route::get('/{id}', [LeerlingenController::class, 'show'])->whereNumber('id')->name('show');
    });

    Route::prefix('meldingen')->name('meldingen.')->group(function () {
        Route::get('/nieuw', [MeldingController::class, 'selectStudent'])
            ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':lvs.meldingen.create')->name('select-student');
        Route::get('/', [MeldingController::class, 'index'])
            ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':lvs.meldingen.view')->name('index');
        Route::get('/add/{id}', [MeldingController::class, 'create'])->whereNumber('id')
            ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':lvs.meldingen.create')->name('create');
        Route::post('/add/{id}', [MeldingController::class, 'store'])->whereNumber('id')
            ->middleware(\App\Http\Middleware\RequirePortalPermission::class.':lvs.meldingen.create')->name('store');
    });
});

// Smartschool diagnostics previously exposed GET routes that could send messages
// or display user details without signing in. These unsafe routes are removed.
// Use the permission-protected Beheer > Smartschool-testbericht instead.

// Development-only helper: never allow a forged Smartschool identity on production.
Route::get('/fake-login', function (\Illuminate\Http\Request $request) {
    if (\App\Services\CentralSchoolSession::enabled()) return redirect()->route('central.schools.index');
    if (\App\Services\LocalSchoolDemo::enabled()) return \App\Services\LocalSchoolDemo::login($request);
    abort_unless(!config('portal_tenancy.enabled') && app()->environment('local') && in_array($request->ip(), ['127.0.0.1', '::1'], true), 404);

    $request->session()->put('ss_user', [
        'id'                => '143',
        'voornaam'          => 'Peter',
        'naam'              => 'Hons',
        'gebruikersnaam'    => 'peter.hons',
        'platform'          => 'atheneumsinttruiden.smartschool.be',
        'groupId'           => '2',
        'groupname'         => 'ICT-coördinator'
    ]);

    return redirect('/'); // of naar /leerlingen indien je wil
});