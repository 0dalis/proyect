<?php

namespace App\Http\Controllers;

use App\Models\CompanyDeletion;
use App\Traits\functions;
use Illuminate\Http\Request;

// Valoración que deja el dueño con el enlace único del último correo
class feedbackController extends Controller{
    use functions;

    public function show(string $token){
        $deletion = $this->find($token);

        return response()->json([
            'company_name' => $deletion->company_name,
            'submitted' => $deletion->feedback_submitted_at !== null,
        ]);
    }

    public function store(Request $request, string $token){
        $deletion = $this->find($token);

        abort_if($deletion->feedback_submitted_at !== null, 409, 'Ya recibimos tu valoración. ¡Gracias!');

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $deletion->forceFill([
            'feedback_rating' => $data['rating'],
            'feedback_comment' => $data['comment'] ?? null,
            'feedback_submitted_at' => now(),
        ])->save();

        return response()->json(['message' => '¡Gracias por tu valoración!']);
    }

    private function find(string $token): CompanyDeletion{
        return CompanyDeletion::query()->purged()->where('feedback_token', $token)->firstOrFail();
    }
}
