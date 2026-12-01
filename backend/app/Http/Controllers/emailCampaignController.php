<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Correos masivos: baja del dueño (enlace firmado) e imágenes del editor visual
class emailCampaignController extends Controller{
    private const ASSETS = 'email-assets';

    // Enlace "Darte de baja" del pie del correo
    public function unsubscribe(User $user){
        $user->forceFill(['marketing_unsubscribed_at' => $user->marketing_unsubscribed_at ?? now()])->save();

        return view('correo.baja', ['user' => $user]);
    }

    // Botón "Cancelar suscripción" de Gmail/Outlook (List-Unsubscribe-Post)
    public function unsubscribeOneClick(User $user){
        $user->forceFill(['marketing_unsubscribed_at' => $user->marketing_unsubscribed_at ?? now()])->save();

        return response()->noContent();
    }

    // Subida desde el editor (GrapesJS manda files[] y espera {data: [url]})
    public function uploadAsset(Request $request){
        $request->validate([
            'files' => ['required', 'array', 'max:10'],
            'files.*' => ['image', 'mimes:jpg,jpeg,png,gif,webp', 'max:4096'],
        ]);

        $urls = collect($request->file('files'))->map(function ($file) {
            $name = Str::uuid().'.'.$file->extension();
            Storage::disk('public')->putFileAs(self::ASSETS, $file, $name);

            return route('correo.imagen', ['file' => $name]);
        });

        return response()->json(['data' => $urls->all()]);
    }

    // Pública: los clientes de correo la descargan al abrir el mensaje
    public function showAsset(string $file){
        $path = self::ASSETS.'/'.$file;
        abort_unless(Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, headers: ['Cache-Control' => 'public, max-age=31536000, immutable']);
    }
}
