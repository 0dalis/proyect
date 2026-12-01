<?php

namespace App\Http\Middleware;

use App\Enums\PlanModule;
use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloquea las rutas de un módulo (`module:payroll`, `module:kiosks`…) si el
 * plan de la empresa no lo incluye.
 */
class EnsureModuleEnabled
{
    public function __construct(private TenantManager $tenants) {}

    public function handle(Request $request, Closure $next, string $module): Response
    {
        $company = $this->tenants->currentOrFail();
        $module = PlanModule::from($module);

        if (! $company->moduleAvailable($module)) {
            return response()->json([
                'message' => "Tu plan {$company->plan->name} no incluye {$module->label()}. Mejora tu plan para usarlo.",
                'code' => 'module_not_in_plan',
            ], 403);
        }

        return $next($request);
    }
}
