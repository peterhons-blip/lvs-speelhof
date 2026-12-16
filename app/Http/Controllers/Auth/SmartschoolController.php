<?php


namespace App\Http\Controllers\Auth;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use App\Services\CentralSchoolSession as Central;
use App\Services\SchoolContext;

class SmartschoolController extends Controller
{
    private $clientId;
    private $clientSecret;
    private $redirectUri;
    private $oauthUrl;

    private function loadSchoolOAuth(): void
    {
        $oauth=app(\App\Services\SchoolPortalSettings::class)->oauth();
        $this->clientId=$oauth['client_id'];$this->clientSecret=$oauth['client_secret'];
        $this->redirectUri=$oauth['redirect_uri'];$this->oauthUrl=$oauth['url'];
    }

    private function centralFailure(Request $request,string $message)
    {
        return Central::enabled()?Central::failure($request,$message):redirect('/')->with('error',$message);
    }

    public function redirect(Request $request)
    {
        if (Central::enabled()) {
            if ($request->session()->has('ss_user')) return redirect()->route('central.schools.index');
            if ($request->session()->get(Central::PENDING)!==SchoolContext::id()) return redirect()->route('central.schools.index');
        }
        try {
            $this->loadSchoolOAuth();
        } catch (\RuntimeException) {
            return $this->centralFailure($request,'Smartschool-aanmelding is tijdelijk niet beschikbaar.');
        }
        abort_unless($this->clientId && $this->clientSecret && $this->redirectUri && filter_var($this->oauthUrl, FILTER_VALIDATE_URL) && parse_url($this->oauthUrl, PHP_URL_SCHEME) === 'https', 503, 'Smartschool-aanmelding is tijdelijk niet beschikbaar.');
        $state = Str::random(64);
        $request->session()->put('smartschool_oauth_started',time());
        $request->session()->put('smartschool_oauth_state',$state);
        $request->session()->put('smartschool_oauth_school',\App\Services\SchoolContext::id());
        $query = http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => 'userinfo',
            'state' => $state,
        ]);

        \Illuminate\Support\Facades\Log::info('Smartschool OAuth redirect', [
            'school_id' => SchoolContext::id(),
            'pending_school_id' => $request->session()->get(Central::PENDING),
            'destination_host' => parse_url($this->oauthUrl, PHP_URL_HOST),
        ]);
        return redirect("{$this->oauthUrl}/OAuth?{$query}");
    }


    // 🔹 Callback van Smartschool
    public function callback(Request $request)
    {
        $state=$request->session()->pull('smartschool_oauth_state');
        $school=$request->session()->pull('smartschool_oauth_school');
        $started=$request->session()->pull('smartschool_oauth_started');
        if ($school!==SchoolContext::id() || (Central::enabled() && ($request->session()->get(Central::PENDING)!==$school || $request->session()->has('ss_user')))
            || !is_int($started) || $started>time() || $started<time()-600
            || !is_string($state) || !is_string($request->query('state')) || !hash_equals($state,$request->query('state'))) {
            \App\Services\PortalActivityLog::record('login','invalid_state');
            return $this->centralFailure($request,'Ongeldige aanmeldsessie. Probeer opnieuw.');
        }
        $code = $request->query('code');

        if (!is_string($code) || $code==='') {
            \App\Services\PortalActivityLog::record('login','missing_code');
            return $this->centralFailure($request,'Geen autorisatiecode ontvangen.');
        }

        try {
            $this->loadSchoolOAuth();
        } catch (\RuntimeException) {
            return $this->centralFailure($request,'Smartschool-aanmelding is tijdelijk niet beschikbaar.');
        }
        // Token and userinfo calls use the fixed central Smartschool API.
        try {
        $response = Http::asForm()->timeout(15)->withOptions(['allow_redirects'=>false])->post('https://oauth.smartschool.be/OAuth/index/token', [
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'redirect_uri' => $this->redirectUri,
            'grant_type' => 'authorization_code',
            'code' => $code,
        ]);

        $data = $response->json();

        if (!$response->successful() || !is_string($data['access_token']??null) || $data['access_token']==='') {
            \App\Services\PortalActivityLog::record('login','token_failed');
            return $this->centralFailure($request,'Geen toegangstoken ontvangen.');
        }


        $accessToken = $data['access_token'];

        // User info ophalen
        $userResponse = Http::withToken($accessToken)->timeout(15)->withOptions(['allow_redirects'=>false])
            ->get('https://oauth.smartschool.be/Api/V1/userinfo');
        if (!$userResponse->ok() || !is_object($userResponse->object())) {
            return $this->centralFailure($request,'Kon gebruikersinformatie niet ophalen.');
        }
        $user = $userResponse->object();
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return $this->centralFailure($request,'Smartschool is tijdelijk niet bereikbaar.');
        }

        $expectedHost=Central::platformHost((string)$this->oauthUrl);
        $platform=is_string($user->platform??null)?$user->platform:'';
        $actualHost=Central::platformHost($platform);
        $main=in_array($user->isMainAccount??null,[1,'1',true],true);
        $co=in_array($user->isCoAccount??null,[1,'1',true],true);
        $username=is_string($user->username??null)?trim($user->username):'';
        if (!$expectedHost || !$actualHost || strcasecmp($expectedHost,$actualHost)!==0 || $main===$co || $username==='' || !is_scalar($user->userID??null) || empty($user->userID)) {
            \App\Services\PortalActivityLog::record('login','invalid_account');
            return $this->centralFailure($request,'Smartschool-accounttype of schoolplatform kon niet worden bevestigd.');
        }
        $accounts=$main?User::where('smartschool_gebruikersnaam',$username)->where('schoolid',\App\Services\SchoolContext::id())->limit(2)->get():collect();
        if ($accounts->count()>1) return $this->centralFailure($request,'Je account kan niet uniek aan deze school worden gekoppeld. Contacteer de beheerder.');
        $baseUser=$accounts->first();
        $ictOnly=\App\Services\SchoolRelease::ictOnly(\App\Services\SchoolContext::id());
        if ($co || !$baseUser) {
            if ($ictOnly) return $this->centralFailure($request,'Voor deze campus kunnen momenteel alleen ICT-beheerders aanmelden.');
            $role=$co?'coaccount':'leerling';
            $access=app(\App\Services\ExternalPortalAccess::class);
            $student=$access->student($username,$role);
            if (!$student || !$access->has($role,'dashboard.view',(int)$student->id)) {
                \App\Services\PortalActivityLog::record('login','access_denied');
            return $this->centralFailure($request,'Je account heeft geen toegang tot dit portaal. Contacteer de school.');
            }
            $identity=[
                'id'=>(string)$user->userID,'voornaam'=>(string)($user->actualUserName??$user->name??''),
                'naam'=>(string)($user->actualUserSurname??$user->surname??''),
                'gebruikersnaam'=>$username,'platform'=>$platform,'principal_type'=>$role,
                'school_id'=>\App\Services\SchoolContext::id(),'leerling_id'=>(int)$student->id,'groupname'=>$co?'Co-account':'Leerling',
            ];
            if (Central::enabled()) Central::establish($request,$identity);
            else {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                $request->session()->put('ss_user',$identity);
            }
            \App\Services\PortalActivityLog::record('login','success',$username,$role);
            return redirect()->route('external.dashboard');
        }

        // 1) Bestaat de gebruiker lokaal?


        if (!$baseUser) {
            \App\Services\PortalActivityLog::record('login','unknown_account');
            return $this->centralFailure($request,'Je account is niet gekend in het LVS. Contacteer de beheerder.');
        }

        // 2) Actuele Smartschool-status is onafhankelijk van de handmatige loginblokkering.
        if ($baseUser->smartschool_active !== null && (int) $baseUser->smartschool_active === 0) {
            \App\Services\PortalActivityLog::record('login','inactive');
            return $this->centralFailure($request,'Je account is niet meer actief volgens Smartschool.');
        }

        // 2) Is login toegestaan / account actief?
        if ((int)($baseUser->allowed_login ?? 0) !== 1) {   // of: $baseUser->active
            \App\Services\PortalActivityLog::record('login','blocked');
            return $this->centralFailure($request,'Je account is gedeactiveerd. Contacteer de beheerder.');
        }

        // 3) Nu pas: groepnaam ophalen
        $dbUser = User::query()
            ->leftJoin('groups', 'users.groupId', '=', 'groups.id')
            ->where('users.schoolid',\App\Services\SchoolContext::id())->where('users.id', $baseUser->id)
            ->first([
                'users.*',
                'groups.groupname as groupname',
            ]);

        if ($ictOnly && mb_strtolower((string)($dbUser->groupname??''))!==mb_strtolower(\App\Services\LibraryAccess::ROLES['ict_coordinator'])) {
            return $this->centralFailure($request,'Voor deze campus kunnen momenteel alleen ICT-beheerders aanmelden.');
        }
        // Only reconstruct known internal EMA destinations. Never redirect to a supplied host.
        $emaIntended = (string) $request->session()->get('intended_url','');
        // 4. Sla de info op in de sessie
        $identity = [
            'id'        => (string)$user->userID,
            'principal_type' => 'staff',
            'school_id' => \App\Services\SchoolContext::id(),
            'voornaam'  => (string)($user->name??''),
            'naam'      => (string)($user->surname??''),
            'gebruikersnaam' => $username,
            'platform'  => $platform,
            'groupId'        => $dbUser->groupId ?? null,
            'groupname'      => $dbUser->groupname ?? null,
        ];
        if (Central::enabled()) {
            Central::establish($request,$identity,(int)$baseUser->id);
            \App\Services\PortalActivityLog::record('login','success',$username,'staff');
            return redirect(Central::destination($request,SchoolContext::id()));
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('ss_user',$identity);

        \App\Services\PortalActivityLog::record('login','success',$username,'staff');
        $emaPath=parse_url($emaIntended,PHP_URL_PATH);
        if (is_string($emaPath) && preg_match('#^/ema/([1-9][0-9]*)(/document)?$#D',$emaPath,$matches)) {
            if (!empty($matches[2])) {
                parse_str((string)parse_url($emaIntended,PHP_URL_QUERY),$query);
                return redirect()->route('ema.document',['id'=>$matches[1]]+(!empty($query['vervoer'])?['vervoer'=>1]:[]));
            }
            return redirect()->route('ema.show',$matches[1]);
        }
        return redirect('/'); // redirect na login
    }

    // 🔹 Logout
    public function logout(Request $request)
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/');
    }
}
