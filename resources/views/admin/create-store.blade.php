<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat toko | {{ $appearance['brand']['name'] }}</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');

        :root {
            --primary: {{ $appearance['theme']['primaryColor'] }};
            --primary-foreground: {{ $appearance['theme']['primaryForegroundColor'] }};
            --primary-glow: {{ $appearance['theme']['primaryGlowColor'] }};
            --accent: {{ $appearance['theme']['accentColor'] }};
            --accent-foreground: {{ $appearance['theme']['accentForegroundColor'] }};
            --background: color-mix(in srgb, var(--primary) 3%, #ffffff);
            --foreground: #182230;
            --muted: #5d6878;
            --border: color-mix(in srgb, var(--primary) 14%, #dbe2ea);
            --danger: #b42318;
            --success: #067647;
            --success-background: #ecfdf3;
            --radius: 0.875rem;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-width: 320px;
            background: var(--background);
            color: var(--foreground);
            font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        .auth-shell {
            min-height: 100vh;
        }

        .form-panel {
            display: flex;
            min-height: 100vh;
            width: 100%;
            max-width: 720px;
            flex-direction: column;
            margin: 0 auto;
            padding: 32px 64px;
        }

        .brand {
            display: inline-flex;
            min-height: 40px;
            width: fit-content;
            align-items: center;
            color: var(--primary);
            font-size: 18px;
            font-weight: 700;
            margin: 0 auto;
            text-decoration: none;
        }

        .brand img {
            display: block;
            height: 40px;
            max-width: 192px;
            object-fit: contain;
            object-position: left center;
        }

        .brand-fallback {
            display: inline-grid;
            width: 32px;
            height: 32px;
            margin-right: 8px;
            place-items: center;
            border-radius: 8px;
            background: var(--primary);
            color: var(--primary-foreground);
            font-size: 15px;
        }

        .form-content {
            display: flex;
            width: 100%;
            max-width: 544px;
            flex: 1;
            flex-direction: column;
            justify-content: center;
            margin: 0 auto;
            padding: 40px 0;
        }

        h1,
        h2,
        p { margin-top: 0; }

        h1 {
            margin-bottom: 10px;
            font-size: clamp(28px, 3vw, 38px);
            line-height: 1.12;
            letter-spacing: -0.02em;
        }

        .subtitle {
            max-width: 570px;
            margin-bottom: 30px;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.7;
        }

        .notice {
            margin-bottom: 20px;
            border: 1px solid #86efac;
            border-radius: 10px;
            background: var(--success-background);
            color: var(--success);
            font-size: 13px;
            font-weight: 600;
            padding: 12px 14px;
        }

        .field { margin-bottom: 20px; }

        label {
            display: block;
            margin-bottom: 8px;
            color: var(--foreground);
            font-size: 14px;
            font-weight: 600;
        }

        input {
            width: 100%;
            height: 44px;
            border: 1px solid var(--border);
            border-radius: 10px;
            background: #ffffff;
            color: var(--foreground);
            font: inherit;
            font-size: 14px;
            outline: none;
            padding: 0 14px;
            transition: border-color 150ms ease, box-shadow 150ms ease;
        }

        input::placeholder { color: #8a95a5; }
        input:focus {
            border-color: var(--primary-glow);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary-glow) 18%, transparent);
        }
        input:focus::placeholder { color: transparent; }

        .helper {
            margin: 7px 0 0;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.5;
        }

        .error {
            margin-top: 7px;
            color: var(--danger);
            font-size: 12px;
            line-height: 1.5;
        }

        .preview {
            margin: 10px 0 0;
            color: var(--muted);
            font-size: 13px;
        }

        .preview strong { color: var(--foreground); }

        .state {
            min-height: 20px;
            margin-top: 7px;
            font-size: 12px;
            font-weight: 600;
        }

        .state.ok { color: var(--success); }
        .state.bad { color: var(--danger); }

        .chips {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 8px;
        }

        .chip {
            border: 1px solid var(--border);
            border-radius: 999px;
            background: #ffffff;
            color: var(--foreground);
            cursor: pointer;
            font: inherit;
            font-size: 12px;
            padding: 6px 11px;
            transition: border-color 150ms ease, background 150ms ease, color 150ms ease;
        }

        .chip:hover {
            border-color: var(--primary);
            background: color-mix(in srgb, var(--primary) 5%, #ffffff);
            color: var(--primary);
        }

        .submit {
            width: 100%;
            height: 44px;
            border: 0;
            border-radius: 10px;
            background: var(--primary);
            color: var(--primary-foreground);
            cursor: pointer;
            font: inherit;
            font-size: 14px;
            font-weight: 700;
            transition: filter 150ms ease, transform 150ms ease;
        }

        .submit:hover { filter: brightness(1.08); }
        .submit:active { transform: translateY(1px); }

        .copyright {
            margin: 0;
            color: var(--muted);
            font-size: 11px;
            text-align: center;
        }

        @media (max-width: 640px) {
            .form-panel { padding: 24px; }
            .form-content { padding: 32px 0; }
        }
    </style>
</head>
<body>
<main class="auth-shell">
    <section class="form-panel" aria-label="Form pembuatan toko">
        <a class="brand" href="{{ url('/') }}" aria-label="{{ $appearance['brand']['name'] }}">
            @if ($appearance['brand']['logo'])
                <img src="{{ $appearance['brand']['logo'] }}" alt="{{ $appearance['brand']['name'] }}">
            @else
                <span class="brand-fallback">{{ mb_strtoupper(mb_substr($appearance['brand']['name'], 0, 1)) }}</span>{{ $appearance['brand']['name'] }}
            @endif
        </a>

        <div class="form-content">
            <h1>Buat toko Anda</h1>
            <p class="subtitle">Buat toko sekarang, lalu lengkapi pengaturan sebelum dipublikasikan. Domain sendiri dapat dihubungkan nanti.</p>

            @if (session('status'))
                <div class="notice">{{ session('status') }}</div>
            @endif

            <form method="POST" action="{{ route('admin.create-store.store') }}" novalidate>
                @csrf

                <div class="field">
                    <label for="store_name">Nama toko</label>
                    <input
                        id="store_name"
                        name="store_name"
                        type="text"
                        placeholder="Contoh: Tokoku Official"
                        value="{{ old('store_name', $storeName) }}"
                        required
                        autocomplete="off"
                    >
                    <p class="helper">Nama ini akan ditampilkan di etalase toko Anda.</p>
                    @error('store_name')
                        <div class="error">{{ $message }}</div>
                    @enderror
                </div>

                <div class="field">
                    <label for="store_handle">URL toko</label>
                    <input
                        id="store_handle"
                        name="store_handle"
                        type="text"
                        placeholder="tokoku"
                        value="{{ old('store_handle', $storeHandle) }}"
                        required
                        autocomplete="off"
                    >
                    <p class="helper">Digunakan sebagai tautan toko dan harus unik.</p>
                    @error('store_handle')
                        <div class="error">{{ $message }}</div>
                    @enderror

                    <div class="preview">URL toko: <strong id="preview-url">{{ $previewUrl }}</strong></div>
                    <div id="availability-status" class="state" aria-live="polite"></div>

                    <div id="suggestion-chips" class="chips" aria-live="polite">
                        @foreach ($suggestions as $suggestion)
                            <button type="button" class="chip" data-suggestion="{{ $suggestion }}">{{ $suggestion }}</button>
                        @endforeach
                    </div>
                </div>

                <button class="submit" type="submit">Buat toko</button>
            </form>
        </div>

        <p class="copyright">© {{ now()->year }} {{ $appearance['brand']['name'] }}. Untuk UMKM Indonesia.</p>
    </section>
</main>

<script>
    const storeNameInput = document.getElementById('store_name');
    const storeHandleInput = document.getElementById('store_handle');
    const previewUrl = document.getElementById('preview-url');
    const availabilityStatus = document.getElementById('availability-status');
    const suggestionChips = document.getElementById('suggestion-chips');
    const checkHandleEndpoint = "{{ route('admin.create-store.check-handle') }}";
    const previewUrlTemplate = @json($previewUrlTemplate);

    let handleManuallyEdited = @json($handleManuallyEdited);
    let debounceTimer = null;
    let handleCheckController = null;

    const normalize = (value) => value
        .toLowerCase()
        .trim()
        .replace(/[\s_]+/g, '-')
        .replace(/[^a-z0-9-]/g, '')
        .replace(/-+/g, '-')
        .replace(/^-|-$/g, '');

    const setPreview = (handle) => {
        previewUrl.textContent = previewUrlTemplate.replace('{handle}', handle || '{handle}');
    };

    const setAvailabilityStatus = (status) => {
        const states = {
            checking: ['Memeriksa ketersediaan...', 'state'],
            available: ['Tersedia', 'state ok'],
            taken: ['Sudah digunakan', 'state bad'],
            throttled: ['Terlalu banyak pemeriksaan. Coba lagi sebentar.', 'state bad'],
            error: ['Ketersediaan belum dapat diperiksa. Coba lagi.', 'state bad'],
        };
        const [message, className] = states[status] ?? ['', 'state'];

        availabilityStatus.textContent = message;
        availabilityStatus.className = className;
    };

    const renderSuggestions = (suggestions) => {
        suggestionChips.innerHTML = '';

        suggestions.forEach((suggestion) => {
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'chip';
            chip.dataset.suggestion = suggestion;
            chip.textContent = suggestion;
            suggestionChips.appendChild(chip);
        });
    };

    const checkHandle = (handle) => {
        handleCheckController?.abort();
        handleCheckController = null;

        if (!handle) {
            setAvailabilityStatus(null);
            renderSuggestions([]);
            return;
        }

        const controller = new AbortController();
        handleCheckController = controller;
        setAvailabilityStatus('checking');

        fetch(`${checkHandleEndpoint}?handle=${encodeURIComponent(handle)}`, {
            signal: controller.signal,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
        })
            .then((response) => {
                if (!response.ok) {
                    const error = new Error(`Handle check failed with status ${response.status}`);
                    error.status = response.status;
                    throw error;
                }

                return response.json();
            })
            .then((payload) => {
                const normalized = payload.handle ?? '';
                previewUrl.textContent = payload.preview_url ?? previewUrlTemplate.replace('{handle}', normalized || '{handle}');
                setAvailabilityStatus(payload.available ? 'available' : 'taken');
                renderSuggestions(payload.suggestions ?? []);
            })
            .catch((error) => {
                if (error.name === 'AbortError') return;

                setAvailabilityStatus(error.status === 429 ? 'throttled' : 'error');
            })
            .finally(() => {
                if (handleCheckController === controller) handleCheckController = null;
            });
    };

    storeNameInput.addEventListener('input', () => {
        if (handleManuallyEdited) return;

        const generated = normalize(storeNameInput.value);
        storeHandleInput.value = generated;
        setPreview(generated);
        setAvailabilityStatus(generated ? 'checking' : null);
        renderSuggestions([]);
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => checkHandle(generated), 260);
    });

    storeHandleInput.addEventListener('input', () => {
        handleManuallyEdited = true;
        const normalized = normalize(storeHandleInput.value);
        storeHandleInput.value = normalized;
        setPreview(normalized);
        setAvailabilityStatus(normalized ? 'checking' : null);
        renderSuggestions([]);
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => checkHandle(normalized), 260);
    });

    suggestionChips.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof HTMLButtonElement)) return;

        const selected = target.dataset.suggestion ?? '';
        storeHandleInput.value = selected;
        handleManuallyEdited = true;
        setPreview(selected);
        checkHandle(selected);
    });

    const initialHandle = storeHandleInput.value.trim();
    setPreview(initialHandle);
    checkHandle(initialHandle);
</script>
</body>
</html>
