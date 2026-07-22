<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password</title>
    @vite('resources/js/password-strength-reset.ts')
    <style>
        :root {
            --bg: #f3f6f9;
            --panel: #ffffff;
            --ink: #0f172a;
            --muted: #475569;
            --line: #d4dbe3;
            --danger: #b91c1c;
            --radius: 14px;
            --shadow: 0 14px 34px rgba(15, 23, 42, 0.12);
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: "IBM Plex Sans", "Segoe UI", Tahoma, sans-serif;
            color: var(--ink);
            background:
                radial-gradient(circle at 14% 8%, #dfece5 0, transparent 40%),
                radial-gradient(circle at 84% 17%, #edf4f0 0, transparent 40%),
                var(--bg);
        }

        .shell {
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 20px;
        }

        .card {
            width: 100%;
            max-width: 540px;
            border: 1px solid #e5eaf0;
            border-radius: var(--radius);
            background: var(--panel);
            box-shadow: var(--shadow);
            padding: 26px;
        }

        h1 {
            margin: 0;
            font-size: 1.85rem;
            line-height: 1.15;
            letter-spacing: -0.02em;
        }

        .subtitle {
            margin: 10px 0 22px;
            color: var(--muted);
        }

        .field {
            margin-bottom: 16px;
        }

        label {
            display: block;
            margin-bottom: 6px;
            font-weight: 600;
        }

        input[type="email"],
        input[type="password"] {
            width: 100%;
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 11px 13px;
            font-size: 1rem;
            color: var(--ink);
            background: #fff;
        }

        input:focus {
            outline: 2px solid #1f7a43;
            outline-offset: 1px;
        }

        .error {
            margin-top: 7px;
            color: var(--danger);
            font-size: 0.84rem;
        }

        .hint {
            margin: 7px 0 0;
            color: var(--muted);
            font-size: 0.82rem;
        }

        .warning {
            margin: 7px 0 0;
            color: #a16207;
            font-size: 0.82rem;
        }

        .btn {
            width: 100%;
            border: 0;
            border-radius: 10px;
            padding: 12px 14px;
            background: linear-gradient(120deg, #14532d, #1c7a43);
            color: #fff;
            font-size: 0.96rem;
            font-weight: 700;
            cursor: pointer;
            margin-top: 4px;
        }

        .btn:hover {
            filter: brightness(1.04);
        }

        @media (max-width: 640px) {
            .shell { padding: 14px; }
            .card { padding: 20px; }
            h1 { font-size: 1.62rem; }
        }
    </style>
</head>
<body>
<main class="shell">
    <section class="card" aria-label="Reset Password Form">
        <h1>Reset your password</h1>
        <p class="subtitle">Enter your account email and choose a new password.</p>

        <form method="POST" action="{{ route('merchant.password.store') }}" novalidate>
            @csrf

            <input type="hidden" name="token" value="{{ $token }}">

            <div class="field">
                <label for="email">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="email">
                @error('email')
                    <div class="error">{{ $message }}</div>
                @enderror
            </div>

            <div class="field">
                <label for="password">New password</label>
                <input id="password" name="password" type="password" required minlength="8" maxlength="128" autocomplete="new-password">
                <p class="hint">Use 8-128 characters with no spaces, including an uppercase letter and a number.</p>
                <p id="password-warning" class="warning" role="status" hidden>This password meets the requirements but is easy to guess. Consider using something longer and unique.</p>
                @error('password')
                    <div class="error">{{ $message }}</div>
                @enderror
            </div>

            <div class="field">
                <label for="password_confirmation">Confirm password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" maxlength="128" autocomplete="new-password">
                @error('password_confirmation')
                    <div class="error">{{ $message }}</div>
                @enderror
            </div>

            <button type="submit" class="btn">Reset password</button>
        </form>
    </section>
</main>
</body>
</html>
