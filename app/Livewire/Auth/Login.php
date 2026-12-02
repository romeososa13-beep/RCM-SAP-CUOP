<?php

namespace App\Livewire\Auth;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Iniciar sesión')]
class Login extends Component
{
    #[Validate('required|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = false;

    public function login()
    {
        $this->validate();

        $correo = Str::lower(trim($this->email));
        // 5 intentos por minuto desde una IP y, aunque cambien de IP, 20 cada 15 minutos por correo.
        $limites = [$correo.'|'.request()->ip() => [5, 60], self::claveCorreo($correo) => [20, 900]];

        foreach ($limites as $clave => [$maximo]) {
            if (RateLimiter::tooManyAttempts($clave, $maximo)) {
                $this->addError('email', 'Demasiados intentos. Intente en '.RateLimiter::availableIn($clave).' s.');

                return;
            }
        }

        if (! Auth::attempt(['email' => $correo, 'password' => $this->password, 'activo' => true], $this->remember)) {
            foreach ($limites as $clave => [, $segundos]) {
                RateLimiter::hit($clave, $segundos);
            }
            $this->addError('email', 'Credenciales incorrectas o usuario desactivado.');

            return;
        }

        foreach (array_keys($limites) as $clave) {
            RateLimiter::clear($clave);
        }
        session()->regenerate();

        return $this->redirectIntended(route('home'));
    }

    public static function claveCorreo(string $correo): string
    {
        return 'login:'.Str::lower(trim($correo));
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}
