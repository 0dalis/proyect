<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Listo · {{ config('legal.product') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f3f4ff; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; color: #1f2937; }
        main { max-width: 26rem; margin: 1rem; padding: 2rem; background: #fff; border-radius: 1rem; box-shadow: 0 1px 3px rgba(0,0,0,.08); text-align: center; }
        h1 { margin: 0 0 .5rem; font-size: 1.35rem; color: #020c68; }
        p { margin: 0; line-height: 1.5; color: #4b5563; }
    </style>
</head>
<body>
    <main>
        <h1>Listo, {{ $user->name }}</h1>
        <p>Ya no recibirás correos de promociones y novedades de {{ config('legal.product') }}.</p>
        <p style="margin-top:.75rem">Seguirás recibiendo los avisos de tu cuenta, como cobros y seguridad.</p>
    </main>
</body>
</html>
