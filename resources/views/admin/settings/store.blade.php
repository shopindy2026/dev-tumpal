<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Store settings</title>
    <style>
        :root {
            --bg: #f4f6f8;
            --panel: #ffffff;
            --ink: #0f172a;
            --muted: #475569;
            --line: #d1d8e0;
            --accent: #154f3a;
            --ok-bg: #ecfdf5;
            --ok-ink: #065f46;
            --danger: #b91c1c;
            --radius: 14px;
            --shadow: 0 14px 34px rgba(15, 23, 42, 0.1);
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            background:
                radial-gradient(circle at 12% 9%, #dfece3 0, transparent 40%),
                radial-gradient(circle at 88% 16%, #edf2ef 0, transparent 36%),
                var(--bg);
            color: var(--ink);
            font-family: "IBM Plex Sans", "Segoe UI", Tahoma, sans-serif;
        }

        .shell {
            max-width: 860px;
            margin: 0 auto;
            padding: 28px 22px 40px;
        }

        .card {
            border: 1px solid #e4e9ef;
            border-radius: var(--radius);
            background: var(--panel);
            box-shadow: var(--shadow);
            padding: 24px;
        }

        .title {
            margin: 0;
            font-size: 1.9rem;
            line-height: 1.1;
            letter-spacing: -0.02em;
        }

        .subtitle {
            margin: 10px 0 22px;
            color: var(--muted);
            max-width: 62ch;
        }

        .ok {
            margin-bottom: 14px;
            border: 1px solid #22c55e;
            border-radius: 10px;
            background: var(--ok-bg);
            color: var(--ok-ink);
            padding: 10px 12px;
            font-weight: 600;
        }

        .field {
            margin-bottom: 16px;
        }

        label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
        }

        input {
            width: 100%;
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 12px 14px;
            font-size: 1rem;
            color: var(--ink);
            background: #fff;
        }

        input:focus {
            outline: 2px solid #1f7a43;
            outline-offset: 1px;
        }

        .helper {
            margin-top: 6px;
            color: #64748b;
            font-size: 0.82rem;
        }

        .error {
            margin-top: 7px;
            color: var(--danger);
            font-size: 0.84rem;
        }

        .submit {
            margin-top: 6px;
            width: 100%;
            border: 0;
            border-radius: 10px;
            padding: 12px 14px;
            background: linear-gradient(120deg, #14532d, #1b733d);
            color: #fff;
            font-size: 0.95rem;
            font-weight: 700;
            cursor: pointer;
        }

        .submit:hover {
            filter: brightness(1.04);
        }

        @media (max-width: 700px) {
            .shell { padding: 18px 14px 28px; }
            .card { padding: 20px; }
            .title { font-size: 1.62rem; }
        }
    </style>
</head>
<body>
<main class="shell">
    <section class="card" aria-label="Store Settings Form">
        <h1 class="title">Store settings</h1>
        <p class="subtitle">Update your basic store information.</p>

        @if (session('status'))
            <div class="ok">{{ session('status') }}</div>
        @endif

        <form method="POST" action="{{ route('admin.settings.store.update') }}" enctype="multipart/form-data" novalidate>
            @csrf
            @method('PUT')

            <div class="field">
                <label for="store_name">Store name</label>
                <input id="store_name" name="store_name" type="text" value="{{ old('store_name', $store->name) }}" required>
                <div class="helper">Shown on your storefront.</div>
                @error('store_name')
                    <div class="error">{{ $message }}</div>
                @enderror
            </div>

            <div class="field">
                <label for="contact_email">Contact email</label>
                <input id="contact_email" name="contact_email" type="email" value="{{ old('contact_email', $store->contact_email) }}">
                <div class="helper">Used for store contact and future notifications.</div>
                @error('contact_email')
                    <div class="error">{{ $message }}</div>
                @enderror
            </div>

            <div class="field">
                <label for="contact_phone">WhatsApp / phone</label>
                <input id="contact_phone" name="contact_phone" type="text" value="{{ old('contact_phone', $store->contact_phone) }}">
                <div class="helper">Used for store contact and click-to-chat later.</div>
                @error('contact_phone')
                    <div class="error">{{ $message }}</div>
                @enderror
            </div>

            <div class="field">
                <label for="logo_file">Logo</label>
                @if ($store->logo_url)
                    <div style="margin-bottom:12px;">
                        <img src="{{ $store->logo_url }}" alt="{{ $store->name }}" style="height:88px;width:88px;border-radius:12px;border:1px solid var(--line);object-fit:cover;">
                    </div>
                @endif
                <input id="logo_file" name="logo_file" type="file" accept=".jpg,.jpeg,.png,.webp,.svg,image/jpeg,image/png,image/webp,image/svg+xml">
                <div class="helper">{{ $store->logo_url ? 'Replace logo with a new JPG, PNG, WEBP, or SVG image or remove it below.' : 'Upload a JPG, PNG, WEBP, or SVG logo.' }}</div>
                @error('logo_file')
                    <div class="error">{{ $message }}</div>
                @enderror
                @if ($store->logo_url)
                    <label class="switch" for="remove_logo" style="margin-top:10px;">
                        <input id="remove_logo" name="remove_logo" type="checkbox" value="1">
                        Remove logo
                    </label>
                @endif
            </div>

            <button type="submit" class="submit">Save changes</button>
        </form>
    </section>
</main>
</body>
</html>
