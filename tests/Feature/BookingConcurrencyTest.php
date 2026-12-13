<?php
namespace Tests\Feature;
use Symfony\Component\Process\Process;
use Tests\TestCase;
class BookingConcurrencyTest extends TestCase
{
    public function test_six_independent_processes_compete_for_one_slot(): void
    {
        $db=storage_path('framework/testing/booking-race-'.bin2hex(random_bytes(6)).'.sqlite');
        touch($db);
        $worker=base_path('tests/Fixtures/booking-race.php');
        $run=fn($mode)=>new Process([PHP_BINARY,$worker,$db,$mode],base_path(),null,null,60);
        $children=[];
        try {
            $seed=$run('seed');$seed->mustRun();
            $barrier=(string)(microtime(true)+3);
            foreach(range(2,7) as $id) {
                $child=new Process([PHP_BINARY,$worker,$db,(string)$id,$barrier],base_path(),null,null,60);
                $child->start();$children[]=$child;
            }
            $outcomes=[];
            foreach($children as $child) {$child->wait();$this->assertTrue($child->isSuccessful(),$child->getErrorOutput().$child->getOutput());$outcomes[]=trim($child->getOutput());}
            $this->assertCount(1,array_filter($outcomes,fn($v)=>$v==='booked'));
            $this->assertCount(5,array_filter($outcomes,fn($v)=>$v==='unavailable'), json_encode($outcomes));
            $verify=$run('verify');$verify->mustRun();$this->assertSame('1',trim($verify->getOutput()));
        } finally {
            foreach($children as $child) if($child->isRunning()) $child->stop();
            foreach([$db,$db.'-wal',$db.'-shm'] as $file) if(is_file($file)) unlink($file);
        }
    }
}
