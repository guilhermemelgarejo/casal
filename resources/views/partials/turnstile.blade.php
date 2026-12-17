@php($turnstileSiteKey = \App\Rules\Turnstile::enabled() ? config('services.turnstile.site_key') : null)
@if($turnstileSiteKey)
    <div class="{{ $class ?? '' }}">
        <div class="cf-turnstile" data-sitekey="{{ $turnstileSiteKey }}" data-language="pt-br" data-theme="auto"></div>
        @error('cf-turnstile-response')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </div>
    @once
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endonce
@endif
