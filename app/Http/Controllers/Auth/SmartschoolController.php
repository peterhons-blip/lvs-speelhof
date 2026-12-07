<?php


namespace App\Http\Controllers\Auth;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use App\Models\User;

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

    public function redirect(Request $request)
    {
        $this->loadSchoolOAuth();
        abort_unless($this->clientId && $this->clientSecret && $this->redirectUri && filter_var($this->oauthUrl, FILTER_VALIDATE_URL) && parse_url($this->oauthUrl, PHP_URL_SCHEME) === 'https', 503, 'Smartschool-aanmelding is tijdelijk niet beschikbaar.');
        $state = Str::random(64);
        $request->session()->put('smartschool_oauth_state',$state);
        $request->session()->put('smartschool_oauth_school',\App\Services\SchoolContext::id());
        $query = http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => 'userinfo',
            'state' => $state,
        ]);

        return redirect("{$this->oauthUrl}/OAuth?{$query}");
    }


    // 🔹 Callback van Smartschool
    public function callback(Request $request)
    {
        $this->loadSchoolOAuth();
        $state=$request->session()->pull('smartschool_oauth_state');
        $school=$request->session()->pull('smartschool_oauth_school');
        if ($school!==\App\Services\SchoolContext::id() || !is_string($state) || !is_string($request->query('state')) || !hash_equals($state,$request->query('state'))) {
            \App\Services\PortalActivityLog::record('login','invalid_state');
            return redirect('/')->with('error','Ongeldige aanmeldsessie. Probeer opnieuw.');
        }
        $code = $request->get('code');

        if (!$code) {
            \App\Services\PortalActivityLog::record('login','missing_code');
            return redirect('/')->with('error', 'Geen autorisatiecode ontvangen.');
        }

        // Access token ophalen
        $response = Http::asForm()->post('https://oauth.smartschool.be/OAuth/index/token', [
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'redirect_uri' => $this->redirectUri,
            'grant_type' => 'authorization_code',
            'code' => $code,
        ]);

        $data = $response->json();

        if (!isset($data['access_token'])) {
            \App\Services\PortalActivityLog::record('login','token_failed');
            return redirect('/')->with('error', 'Geen toegangstoken ontvangen.');
        }


        $accessToken = $data['access_token'];

        // User info ophalen
        $userResponse = Http::withHeaders([
            'Authorization' => "Bearer {$accessToken}"
        ])->get("https://oauth.smartschool.be/Api/V1/userinfo");

        if (!$userResponse->ok()) {
            throw new \Exception('Kon gebruikersinformatie niet ophalen.');
        }

        $user = $userResponse->object(); // ->userID, ->name, ->surname, ->username, ->platform

        $expectedHost=parse_url(str_contains((string)$this->oauthUrl,'://')?(string)$this->oauthUrl:'https://'.$this->oauthUrl,PHP_URL_HOST);
        $platform=(string)($user->platform??'');
        $actualHost=parse_url(str_contains($platform,'://')?$platform:'https://'.$platform,PHP_URL_HOST);
        $main=in_array($user->isMainAccount??null,[1,'1',true],true);
        $co=in_array($user->isCoAccount??null,[1,'1',true],true);
        $username=trim((string)($user->username??''));
        if (!$expectedHost || !$actualHost || strcasecmp($expectedHost,$actualHost)!==0 || $main===$co || $username==='' || empty($user->userID)) {
            \App\Services\PortalActivityLog::record('login','invalid_account');
            return redirect('/')->with('error','Smartschool-accounttype of schoolplatform kon niet worden bevestigd.');
        }
        $accounts=$main?User::where('smartschool_gebruikersnaam',$username)->where('schoolid',\App\Services\SchoolContext::id())->limit(2)->get():collect();
        if ($accounts->count()>1) return redirect('/')->with('error','Je account kan niet uniek aan deze school worden gekoppeld. Contacteer de beheerder.');
        $baseUser=$accounts->first();
        if ($co || !$baseUser) {
            $role=$co?'coaccount':'leerling';
            $access=app(\App\Services\ExternalPortalAccess::class);
            $student=$access->student($username,$role);
            if (!$student || !$access->has($role,'dashboard.view',(int)$student->id)) {
                \App\Services\PortalActivityLog::record('login','access_denied');
            return redirect('/')->with('error','Je account heeft geen toegang tot dit portaal. Contacteer de school.');
            }
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->put('ss_user',[
                'id'=>(string)$user->userID,'voornaam'=>(string)($user->actualUserName??$user->name??''),
                'naam'=>(string)($user->actualUserSurname??$user->surname??''),
                'gebruikersnaam'=>$username,'platform'=>$platform,'principal_type'=>$role,
                'school_id'=>\App\Services\SchoolContext::id(),'leerling_id'=>(int)$student->id,'groupname'=>$co?'Co-account':'Leerling',
            ]);
            \App\Services\PortalActivityLog::record('login','success',$username,$role);
            return redirect()->route('external.dashboard');
        }

        // 1) Bestaat de gebruiker lokaal?


        if (!$baseUser) {
            \App\Services\PortalActivityLog::record('login','unknown_account');
            return redirect('/')->with('error', 'Je account is niet gekend in het LVS. Contacteer de beheerder.');
        }

        // 2) Actuele Smartschool-status is onafhankelijk van de handmatige loginblokkering.
        if ($baseUser->smartschool_active !== null && (int) $baseUser->smartschool_active === 0) {
            \App\Services\PortalActivityLog::record('login','inactive');
            return redirect('/')->with('error', 'Je account is niet meer actief volgens Smartschool.');
        }

        // 2) Is login toegestaan / account actief?
        if ((int)($baseUser->allowed_login ?? 0) !== 1) {   // of: $baseUser->active
            \App\Services\PortalActivityLog::record('login','blocked');
            return redirect('/')->with('error', 'Je account is gedeactiveerd. Contacteer de beheerder.');
        }

        // 3) Nu pas: groepnaam ophalen
        $dbUser = User::query()
            ->leftJoin('groups', 'users.groupId', '=', 'groups.id')
            ->where('users.schoolid',\App\Services\SchoolContext::id())->where('users.id', $baseUser->id)
            ->first([
                'users.*',
                'groups.groupname as groupname',
            ]);

        // Only reconstruct known internal EMA destinations. Never redirect to a supplied host.
        $emaIntended = (string) $request->session()->get('intended_url','');
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        // 4. Sla de info op in de sessie
        $request->session()->put('ss_user', [
            'id'        => $user->userID,
            'principal_type' => 'staff',
            'school_id' => \App\Services\SchoolContext::id(),
            'voornaam'  => $user->name,
            'naam'      => $user->surname,
            'gebruikersnaam' => $user->username,
            'platform'  => $user->platform,
            'groupId'        => $dbUser->groupId ?? null,
            'groupname'      => $dbUser->groupname ?? null,
        ]);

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
