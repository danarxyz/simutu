{{-- Toolbar formatting WA — dipakai dalam container border, atau standalone dengan kelas wrapper dari pemanggil --}}
<div x-data="{
    wrapWa(mark) {
        const ta  = document.getElementById('{{ $targetId }}');
        if (!ta) return;
        const s   = ta.selectionStart;
        const e   = ta.selectionEnd;
        const sel = ta.value.slice(s, e);
        const ins = sel.length ? mark + sel + mark : mark + mark;
        document.execCommand('insertText', false, ins) ||
            (ta.value = ta.value.slice(0, s) + ins + ta.value.slice(e));
        const cur = sel.length ? s + ins.length : s + mark.length;
        ta.setSelectionRange(cur, cur);
        ta.focus();
        ta.dispatchEvent(new Event('input',  { bubbles: true }));
        ta.dispatchEvent(new Event('change', { bubbles: true }));
    }
}"
     class="flex items-center justify-between px-2 py-1.5 bg-gray-50 border-b border-gray-200">
    <div class="flex gap-1">
        <button type="button" @click="wrapWa('*')"
                aria-label="Tebalkan teks"
                x-tooltip="'Tebal — *teks*'"
                class="w-7 h-7 flex items-center justify-center rounded hover:bg-gray-200 text-gray-600 font-bold text-sm transition">B</button>
        <button type="button" @click="wrapWa('_')"
                aria-label="Miringkan teks"
                x-tooltip="'Miring — _teks_'"
                class="w-7 h-7 flex items-center justify-center rounded hover:bg-gray-200 text-gray-500 italic text-sm transition">I</button>
        <button type="button" @click="wrapWa('~')"
                aria-label="Coret teks"
                x-tooltip="'Coret — ~teks~'"
                class="w-7 h-7 flex items-center justify-center rounded hover:bg-gray-200 text-gray-500 text-sm transition line-through">S</button>
    </div>
    <span x-tooltip="'Blok teks dulu, lalu klik tombol format'"
          aria-hidden="true"
          class="text-gray-400 cursor-default">
        @svg('heroicon-o-question-mark-circle', 'w-4 h-4', ['aria-hidden' => 'true'])
    </span>
</div>
