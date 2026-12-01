<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Program</title>
    <style>
        :root { color-scheme: light; font-family: system-ui, sans-serif; color: #172554; background: #f4f7fb; }
        * { box-sizing: border-box; }
        body { margin: 0; }
        main { width: min(1100px, calc(100% - 32px)); margin: 48px auto; }
        h1 { margin: 0 0 8px; font-size: clamp(2rem, 4vw, 3rem); }
        .intro { margin: 0 0 28px; color: #52627a; }
        .programs { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; }
        .program { overflow: hidden; border: 1px solid #dbe4f0; border-radius: 16px; background: #fff; box-shadow: 0 8px 24px #1725540d; }
        .program img { display: block; width: 100%; aspect-ratio: 16 / 10; object-fit: cover; background: #e8eef7; }
        .program-body { padding: 18px; }
        h2 { margin: 0 0 8px; font-size: 1.15rem; }
        .description { margin: 0; color: #52627a; line-height: 1.6; white-space: pre-line; }
        .empty { padding: 28px; border: 1px dashed #b8c6d9; border-radius: 14px; color: #52627a; background: #fff; }
    </style>
</head>
<body>
<main>
    <h1>Program</h1>
    <p class="intro">Informasi program yang tersedia.</p>

    <section class="programs" aria-label="Daftar program">
        @forelse ($programs as $program)
            @php /** @var \App\Models\Program $program */ @endphp
            <article class="program">
                @if ($program->image)
                    <img src="{{ asset('storage/' . $program->image) }}" alt="{{ $program->nama }}">
                @endif
                <div class="program-body">
                    <h2>{{ $program->nama }}</h2>
                    @if ($program->deskripsi)
                        <p class="description">{{ $program->deskripsi }}</p>
                    @endif
                </div>
            </article>
        @empty
            <p class="empty">Belum ada program yang tersedia.</p>
        @endforelse
    </section>
</main>
</body>
</html>
