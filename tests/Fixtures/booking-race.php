<?php
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$path=$argv[1];
$root=realpath(__DIR__.'/../../storage/framework/testing');
if (realpath(dirname($path)) !== $root) throw new RuntimeException('Isolated test path required');
config(['database.default'=>'sqlite','database.connections.sqlite.database'=>$path,'database.connections.sqlite.busy_timeout'=>10000,'cache.default'=>'array','mail.default'=>'array','queue.default'=>'sync','services.google_apps_script.web_app_url'=>'','services.google_apps_script.shared_secret'=>'']);
Illuminate\Support\Facades\DB::purge();
use App\Models\User;
use App\Models\DoctorProfile;
use App\Services\AppointmentBookingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
if ($argv[2]==='seed') {
    Illuminate\Support\Facades\DB::statement('PRAGMA journal_mode=WAL');
    Illuminate\Support\Facades\Artisan::call('migrate',['--force'=>true]);
    for($i=0;$i<7;$i++) {
        $u=User::create(['first_name'=>'Race','last_name'=>'Test','name'=>'Race Test','email'=>'race'.$i.'@example.test','password'=>password_hash('isolated-test-only',PASSWORD_BCRYPT,['cost'=>4])]);
        $u->forceFill(['role'=>$i===0?User::ROLE_APPROVED_DOCTOR:User::ROLE_PARENT,'email_verified_at'=>now()])->save();
        if($i===0) $doctor=$u;
    }
    $p=$doctor->doctorProfile()->create(['phone'=>'000','professional_title'=>'Dr','specialty'=>'Pediatrics','qualification'=>'Test','institution'=>'Test','years_experience'=>1,'city'=>'Test','license_number'=>'RACE','issuing_authority'=>'Test','status'=>DoctorProfile::STATUS_APPROVED,'is_public'=>true,'timezone'=>'UTC','availability_published_at'=>now()]);
    $start=CarbonImmutable::now('UTC')->addDays(3)->setTime(10,0);
    $p->availabilityPeriods()->create(['day_of_week'=>$start->dayOfWeek,'starts_at'=>'09:00','ends_at'=>'12:00']);
    $p->consultationOptions()->create(['type'=>'online','duration_minutes'=>30,'fee'=>0,'is_active'=>true]);
    echo 'seeded';exit;
}
if($argv[2]==='verify') {echo App\Models\Appointment::count();exit;}
$start=CarbonImmutable::now('UTC')->addDays(3)->setTime(10,0);
while(microtime(true)<(float)$argv[3]) usleep(10000);
$key=(string)Str::uuid();
try {
    // SQLite on PHP < 8.4 may refuse to upgrade a read lock ("database is locked") where MySQL waits for the row lock,
    // so a refused attempt is repeated. The outcome under test stays the same: exactly one booking.
    retry(40, fn()=>app(AppointmentBookingService::class)->book(User::findOrFail((int)$argv[2]),1,1,$start,$key), fn()=>random_int(20,120),
        fn($e)=>$e instanceof Illuminate\Database\QueryException && str_contains($e->getMessage(),'database is locked'));
    echo 'booked';
} catch (Illuminate\Validation\ValidationException $e) {echo 'unavailable';}
catch (Throwable $e) {fwrite(STDERR, $e->getMessage()); exit(1);}
