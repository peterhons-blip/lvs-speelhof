<?php

namespace App\Services;

use Illuminate\Support\Facades\{Cache, Crypt, Storage};

/** Only temporary passwords, encrypted and bound to the exact school/student/scope. */
final class StudentAccessLetterCodes
{
    public const DAYS=14;

    private static function path(int $school,int $student): string
    {
        return 'student-access-codes/'.$school.'/'.$student.'.enc';
    }

    private static function countFor(string $scope): int
    {
        return match($scope){'student'=>1,'parents'=>2,'all'=>3,default=>0};
    }

    public static function save(int $student,string $username,string $scope,#[\SensitiveParameter] array $passwords): void
    {
        $school=SchoolContext::id();
        $payload=Crypt::encryptString(json_encode(['school'=>$school,'student'=>$student,'username'=>$username,
            'scope'=>$scope,'expires'=>now()->addDays(self::DAYS)->timestamp,'passwords'=>$passwords],JSON_THROW_ON_ERROR));
        if (!Storage::disk('local')->put(self::path($school,$student),$payload)) {
            throw new \RuntimeException('Tijdelijke codes konden niet veilig worden bewaard.');
        }
    }

    public static function forget(int $student): void
    {
        $disk=Storage::disk('local');
        $path=self::path(SchoolContext::id(),$student);
        if ($disk->exists($path) && !$disk->delete($path)) {
            throw new \RuntimeException('Eerdere tijdelijke codes konden niet veilig worden ingetrokken.');
        }
    }

    public static function available(int $student,?object $status): bool
    {
        if (!$status || (int)$status->school_id!==SchoolContext::id() || (int)$status->student_id!==$student
            || !in_array($status->status,['mailed','downloaded','unconfirmed'],true)
            || self::countFor((string)$status->scope)===0 || (int)$status->confirmed_slots!==self::countFor((string)$status->scope)) return false;
        $disk=Storage::disk('local');
        $path=self::path(SchoolContext::id(),$student);
        try {
            return $disk->exists($path) && $disk->lastModified($path)>now()->subDays(self::DAYS)->timestamp;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function read(int $student,string $username,?object $status): ?array
    {
        if (!self::available($student,$status)) return null;
        try {
            $encrypted=Storage::disk('local')->get(self::path(SchoolContext::id(),$student));
            $data=json_decode(Crypt::decryptString($encrypted),true,512,JSON_THROW_ON_ERROR);
            $slots=match($status->scope){'student'=>[0],'parents'=>[1,2],'all'=>[0,1,2]};
            if (($data['school']??null)!==SchoolContext::id() || ($data['student']??null)!==$student
                || ($data['username']??null)!==$username || ($data['scope']??null)!==$status->scope
                || !is_int($data['expires']??null) || $data['expires']<=now()->timestamp
                || !is_array($data['passwords']??null) || array_keys($data['passwords'])!==$slots) return null;
            foreach ($data['passwords'] as $password) if (!is_string($password) || $password==='') return null;
            return $data['passwords'];
        } catch (\Throwable) {
            // Never report an exception carrying decrypted data.
            return null;
        }
    }

    /** The scheduler only removes expired encrypted files, never reads or logs the passwords. */
    public static function prune(): void
    {
        $disk=Storage::disk('local');
        foreach ($disk->allFiles('student-access-codes') as $path) {
            if (!preg_match('#^student-access-codes/([1-9][0-9]*)/([1-9][0-9]*)\.enc$#D',$path,$matches)) continue;
            $locks=[];
            try {
                if ($disk->lastModified($path)>now()->subDays(self::DAYS)->timestamp) continue;
                foreach ([0,1,2] as $slot) {
                    $lock=Cache::lock('coaccount-write:'.$matches[1].':'.$matches[2].':'.$slot,60);
                    if (!$lock->get()) continue 2;
                    $locks[]=$lock;
                }
                if ($disk->exists($path) && $disk->lastModified($path)<=now()->subDays(self::DAYS)->timestamp) $disk->delete($path);
            } catch (\Throwable) {
                // A later cleanup can retry; expiry is enforced independently on every reprint.
            } finally {
                foreach (array_reverse($locks) as $lock) $lock->release();
            }
        }
    }
}
