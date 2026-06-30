@if($eventType && count($vars))
    <div x-data
         class="flex flex-wrap gap-2 py-1">
        @foreach($vars as $v)
            <button
                type="button"
                x-tooltip="'Contoh: {{ addslashes($v['example']) }}'"
                x-data="{ varKey: @js($v['key']) }"
                @click="
                    const ta  = document.getElementById('wa-body-textarea');
                    if (!ta) return;
                    const ins = '{{' + varKey + '}}';
                    const s   = ta.selectionStart ?? ta.value.length;
                    const e   = ta.selectionEnd   ?? ta.value.length;
                    ta.focus();
                    document.execCommand('insertText', false, ins) ||
                        (ta.value = ta.value.slice(0, s) + ins + ta.value.slice(e),
                         ta.setSelectionRange(s + ins.length, s + ins.length));
                    ta.dispatchEvent(new Event('input',  { bubbles: true }));
                    ta.dispatchEvent(new Event('change', { bubbles: true }));
                "
                class="inline-flex items-center gap-1.5 rounded-full border border-gray-200 bg-gray-50 hover:bg-primary-50 hover:border-primary-300 hover:text-primary-700 px-3 py-1 text-xs font-medium text-gray-600 transition cursor-pointer select-none">
                <span class="text-gray-400">+</span>
                {{ $v['label'] }}
            </button>
        @endforeach
    </div>
    <p class="text-xs text-gray-400 mt-1 mb-2">Klik untuk sisipkan ke posisi kursor dalam teks pesan.</p>
@elseif(!$eventType)
    <p class="text-sm text-gray-400 italic">Pilih Jenis Event untuk melihat variabel yang tersedia.</p>
@endif
