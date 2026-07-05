{{-- Unified editor: chips + toolbar + textarea dalam satu box --}}
<div x-data class="overflow-hidden rounded-lg border border-gray-200 dark:border-white/10">

    {{-- Chips sisipkan variabel --}}
    @if($eventType && count($vars))
        <div class="flex flex-wrap gap-2 border-b border-gray-200 bg-gray-50 px-3 pb-3 pt-4 dark:border-white/10 dark:bg-white/5">
            <span class="w-full text-xs text-gray-400">Sisipkan ke pesan:</span>
            @foreach($vars as $v)
                <button
                    type="button"
                    x-tooltip="'Contoh: {{ addslashes($v['example']) }}'"
                    x-data="{ varKey: @js($v['key']) }"
                    @click="
                        const ta  = $refs.bodyTextarea;
                        if (!ta) return;
                        const ins = '{' + '{' + varKey + '}' + '}';
                        const s   = ta.selectionStart ?? ta.value.length;
                        const e   = ta.selectionEnd   ?? ta.value.length;
                        ta.focus();
                        document.execCommand('insertText', false, ins) ||
                            (ta.value = ta.value.slice(0, s) + ins + ta.value.slice(e),
                             ta.setSelectionRange(s + ins.length, s + ins.length));
                        ta.dispatchEvent(new Event('input',  { bubbles: true }));
                        ta.dispatchEvent(new Event('change', { bubbles: true }));
                    "
                    class="inline-flex cursor-pointer select-none items-center gap-1.5 rounded-full border border-gray-200 bg-white px-3 py-1 text-xs font-medium text-gray-600 transition hover:border-primary-300 hover:bg-primary-50 hover:text-primary-700 dark:border-white/20 dark:bg-white/5 dark:text-gray-300">
                    <span class="text-gray-400">+</span>
                    {{ $v['label'] }}
                </button>
            @endforeach
        </div>
    @endif

    {{-- Toolbar format --}}
    <div x-data="{
            wrapWa(mark) {
                const ta  = $refs.bodyTextarea;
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
         class="flex items-center justify-between border-b border-gray-200 bg-gray-50 px-2 py-1.5 dark:border-white/10 dark:bg-white/5">
        <div class="flex gap-1">
            <button type="button" @click="wrapWa('*')"
                    aria-label="Tebalkan teks"
                    x-tooltip="'Tebal — *teks*'"
                    class="flex h-7 w-7 items-center justify-center rounded text-sm font-bold text-gray-600 transition hover:bg-gray-200 dark:text-gray-300 dark:hover:bg-white/10">B</button>
            <button type="button" @click="wrapWa('_')"
                    aria-label="Miringkan teks"
                    x-tooltip="'Miring — _teks_'"
                    class="flex h-7 w-7 items-center justify-center rounded text-sm italic text-gray-500 transition hover:bg-gray-200 dark:text-gray-300 dark:hover:bg-white/10">I</button>
            <button type="button" @click="wrapWa('~')"
                    aria-label="Coret teks"
                    x-tooltip="'Coret — ~teks~'"
                    class="flex h-7 w-7 items-center justify-center rounded text-sm text-gray-500 line-through transition hover:bg-gray-200 dark:text-gray-300 dark:hover:bg-white/10">S</button>
        </div>
    </div>

    {{-- Textarea --}}
    <textarea
        x-ref="bodyTextarea"
        wire:model.live.debounce.400ms="data.body"
        id="wa-body-textarea"
        aria-label="Isi pesan WhatsApp"
        rows="7"
        placeholder="Tulis pesan di sini..."
        class="block w-full resize-none border-0 bg-white px-3 py-2.5 text-sm text-gray-950 placeholder-gray-400 focus:outline-none focus:ring-0 dark:bg-gray-900 dark:text-white dark:placeholder-gray-500"
    ></textarea>
</div>
