<?php

namespace App\Http\Controllers;

use App\Models\Kiosk;
use App\Traits\functions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Alta de kioskos desde el panel. El token se muestra una sola vez para
 * configurar la tableta o PC de la entrada.
 */
class kioskController extends Controller{
    use functions;

    public function index(): JsonResponse{
        return response()->json(Kiosk::query()->with('office:id,name')->get());
    }

    public function store(Request $request): JsonResponse{
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'office_id' => ['required', $this->tenantExists('offices')],
            'theme' => ['sometimes', 'in:'.implode(',', Kiosk::THEMES)],
        ]);

        $kiosk = new Kiosk($data);
        $token = $kiosk->issueToken();

        return response()->json([...$kiosk->load('office:id,name')->toArray(), 'token' => $token], 201);
    }

    public function update(Request $request, Kiosk $kiosk): JsonResponse{
        $kiosk->update($request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'office_id' => ['sometimes', $this->tenantExists('offices')],
            'is_active' => ['sometimes', 'boolean'],
            'theme' => ['sometimes', 'in:'.implode(',', Kiosk::THEMES)],
        ]));

        return response()->json($kiosk);
    }

    public function regenerateToken(Kiosk $kiosk): JsonResponse{
        $token = $kiosk->issueToken();
        $this->logActivity('updated', $kiosk, "Generó un código de activación nuevo para {$kiosk->name}");

        return response()->json(['token' => $token]);
    }

    /**
     * Las checadas hechas en él se conservan (kiosk_id queda en null) y la pantalla,
     * al no reconocer su token, vuelve a pedir activación.
     */
    public function destroy(Kiosk $kiosk): JsonResponse{
        $kiosk->delete();

        return response()->json(status: 204);
    }
}
