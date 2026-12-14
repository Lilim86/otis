<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Caja blanca: OtpService::generar() y verificar() (segundo factor de autenticación). */
class OtpServiceTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(): User
    {
        return User::create(['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@otis.com', 'password' => 'secret123']);
    }

    public function test_codigo_tiene_6_digitos(): void
    {
        $this->assertMatchesRegularExpression('/^\d{6}$/', app(OtpService::class)->generar($this->usuario()));
    }

    public function test_codigo_correcto_se_acepta_una_sola_vez(): void
    {
        $otp = app(OtpService::class);
        $u = $this->usuario();
        $codigo = $otp->generar($u);
        $this->assertTrue($otp->verificar($u, $codigo));
        $this->assertFalse($otp->verificar($u, $codigo));
    }

    public function test_codigo_incorrecto_se_rechaza(): void
    {
        $otp = app(OtpService::class);
        $u = $this->usuario();
        $codigo = $otp->generar($u);
        $this->assertFalse($otp->verificar($u, $codigo === '000000' ? '111111' : '000000'));
    }

    public function test_codigo_vencido_se_rechaza(): void
    {
        $otp = app(OtpService::class);
        $u = $this->usuario();
        $codigo = $otp->generar($u);
        Carbon::setTestNow(now()->addMinutes(6));
        $this->assertFalse($otp->verificar($u, $codigo));
        Carbon::setTestNow();
    }

    public function test_se_bloquea_tras_5_intentos_fallidos(): void
    {
        $otp = app(OtpService::class);
        $u = $this->usuario();
        $codigo = $otp->generar($u);
        $malo = $codigo === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $otp->verificar($u, $malo);
        }
        $this->assertFalse($otp->verificar($u, $codigo));
    }

    public function test_un_codigo_nuevo_anula_el_anterior(): void
    {
        $otp = app(OtpService::class);
        $u = $this->usuario();
        $viejo = $otp->generar($u);
        $nuevo = $otp->generar($u);
        $this->assertFalse($viejo !== $nuevo && $otp->verificar($u, $viejo));
        $this->assertTrue($otp->verificar($u, $nuevo));
    }
}
