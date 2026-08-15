<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>Pomobo</title>
    <style>
        :root {
            font-family: ui-sans-serif, system-ui, sans-serif;
            color: #17211b;
            background: #f4f7f5;
        }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 1.5rem; }
        main { width: min(100%, 42rem); padding: clamp(1.5rem, 6vw, 4rem); border: 1px solid #cad8cf; border-radius: 1.25rem; background: #fff; box-shadow: 0 1rem 3rem rgb(23 33 27 / 8%); }
        h1 { margin: 0; font-size: clamp(2.5rem, 12vw, 5.5rem); letter-spacing: -0.06em; color: #176b43; }
        p { margin: 1rem 0 0; max-width: 34rem; font-size: clamp(1rem, 3vw, 1.25rem); line-height: 1.6; }
        small { display: block; margin-top: 2rem; color: #597065; }
        @media (prefers-color-scheme: dark) {
            :root { color: #e9f2ed; background: #0f1712; }
            main { border-color: #2c4938; background: #17251d; box-shadow: none; }
            h1 { color: #66d69a; }
            small { color: #a9bdb1; }
        }
    </style>
</head>
<body>
    <main>
        <h1>Pomobo</h1>
        <p>The technical foundation is ready. Product features will be added only after their specification has been agreed.</p>
        <small>Self-hosted · Laravel · SQLite</small>
    </main>
</body>
</html>
