<?php

namespace App\Providers;

use App\Models\Rol;
use App\Models\User;
use App\Policies\ComprobanteParticularPolicy;
use App\Policies\ConsultaPagoParticularPolicy;
use App\Policies\HistorialPagosPacientePolicy;
use App\Policies\LiquidacionPolicy;
use App\Policies\PagoParticularPolicy;
use App\Policies\RolPolicy;
use App\Policies\UserPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Rol::class, RolPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::define('liquidarParticular', [LiquidacionPolicy::class, 'liquidarParticular']);
        Gate::define('registrarPagoParticular', [PagoParticularPolicy::class, 'registrarPagoParticular']);
        Gate::define('emitirComprobanteParticular', [ComprobanteParticularPolicy::class, 'emitirComprobanteParticular']);
        Gate::define('consultarPagosParticulares', [ConsultaPagoParticularPolicy::class, 'consultarPagosParticulares']);
        Gate::define('consultarHistorialPagos', [HistorialPagosPacientePolicy::class, 'consultarHistorialPagos']);
        foreach ([
            'anularPagoParticular' => 'RF-037',
            'liquidarCuotaModeradora' => 'RF-038',
            'registrarRecaudo' => 'RF-039',
            'emitirComprobanteCuota' => 'RF-040',
            'consultarRecaudos' => 'RF-041',
            'anularRecaudo' => 'RF-042',
            'crearTramiteEps' => 'RF-043',
            'adjuntarSoporteEps' => 'RF-044',
            'radicarTramiteEps' => 'RF-045',
            'consultarTramiteEps' => 'RF-047',
            'listarTramitesEps' => 'RF-048',
            'informeAtenciones' => 'RF-049',
            'informeIngresos' => 'RF-050',
            'informeRecaudos' => 'RF-051',
            'informeRemisiones' => 'RF-052',
            'informeTramites' => 'RF-053',
            'exportarInformes' => 'RF-062',
            'consultarAuditoria' => 'RF-063',
            'actualizarEstadoTramiteEps' => 'RF-046',
        ] as $habilidad => $permiso) {
            Gate::define($habilidad, static fn (User $user): bool => $user->tienePermiso($permiso));
        }
        ResetPassword::toMailUsing(function (User $user, #[\SensitiveParameter] string $token): MailMessage {
            $url = rtrim(config('app.url'), '/').route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false);

            return (new MailMessage)->markdown('mail.password-reset')
                ->from(config('mail.from.address'), 'MEDISOFT')
                ->subject('Recuperar contraseña de MEDISOFT')->greeting('Hola')
                ->line('Recibimos una solicitud para restablecer la contraseña de tu cuenta interna.')
                ->action('Restablecer contraseña', $url)
                ->line('Este enlace caduca en '.config('auth.passwords.'.config('auth.defaults.passwords').'.expire').' minutos y solo puede utilizarse una vez.')
                ->line('Si no solicitaste este cambio, ignora el mensaje.');
        });
    }
}
