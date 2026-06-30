@if(count($warnings))
    <div class="space-y-2">
        @foreach($warnings as $warning)
            @php
                $danger = $warning['level'] === 'danger';
            @endphp
            <div @class([
                'rounded-lg border px-3 py-2 text-xs leading-relaxed',
                'border-red-200 bg-red-50 text-red-700' => $danger,
                'border-amber-200 bg-amber-50 text-amber-700' => ! $danger,
            ])>
                {{ $warning['message'] }}
            </div>
        @endforeach
    </div>
@else
    <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-700">
        Struktur pesan sudah sesuai guardrail dasar SIMUTU.
    </div>
@endif
