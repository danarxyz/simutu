<?php

namespace App\Filament\Admin\Resources\WaTemplateResource\Pages;

use App\Filament\Admin\Resources\WaTemplateResource;
use App\Filament\Concerns\HasOrderedFormActions;
use App\Services\WaNotificationService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redis;

class EditWaTemplate extends EditRecord
{
    use HasOrderedFormActions;

    protected static string $resource = WaTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Mengirim WA sungguhan; izin ubah diperiksa ulang di tiap permintaan.
            Action::make('testSend')
                ->authorize(fn (): bool => WaTemplateResource::canEdit($this->getRecord()))
                ->label('Kirim Uji')
                ->icon('heroicon-o-paper-airplane')
                ->color('gray')
                ->slideOver()
                ->modalHeading('Kirim Pesan Uji')
                ->modalDescription('Kirim pesan ke nomor tertentu untuk memastikan template tampil dengan benar di WhatsApp. Pesan ini tidak dihitung ke batas pengiriman bulanan.')
                ->modalSubmitActionLabel('Kirim Sekarang')
                ->form(function () {
                    $event = $this->record->event_type;
                    $examples = collect($event->varExamples())->map(fn ($m) => $m[1])->all();
                    $preview = e($this->record->body);

                    foreach ($examples as $var => $val) {
                        $preview = str_replace(
                            '{{'.$var.'}}',
                            '<span class="font-semibold text-primary-700">'.e($val).'</span>',
                            $preview
                        );
                    }

                    $preview = preg_replace('/\*([^*\n]+)\*/', '<strong>$1</strong>', $preview);
                    $preview = preg_replace('/_([^_\n]+)_/', '<em>$1</em>', $preview);
                    $preview = nl2br($preview);

                    $vars = [];
                    foreach ($event->varExamples() as $var => $meta) {
                        $vars[] = ['key' => $var, 'label' => $meta[0], 'example' => $meta[1]];
                    }

                    return [
                        View::make('filament.schemas.wa-vars-readonly')
                            ->viewData(['vars' => $vars]),

                        View::make('filament.schemas.wa-body-preview')
                            ->viewData(['preview' => $preview, 'body' => $this->record->body, 'eventType' => $event->value]),

                        TextInput::make('target_phone')
                            ->label('Nomor Tujuan Uji')
                            ->default(fn () => Auth::user()?->phone_number ?? '')
                            ->required()
                            ->placeholder('08xx atau 628xx')
                            ->tel()
                            ->helperText('Pre-filled dari nomor profil Anda. Dapat diubah.'),
                    ];
                })
                ->action(function (array $data) {
                    $userId = Auth::id();
                    $rateKey = "wa_test_limit:{$userId}:".now()->format('Y-m-d-H');

                    if ((int) Redis::get($rateKey) >= 5) {
                        Notification::make()
                            ->title('Kamu sudah mencoba kirim 5 kali dalam 1 jam.')
                            ->body('Tunggu sebentar sebelum mencoba lagi.')
                            ->warning()
                            ->send();

                        return;
                    }

                    $phone = preg_replace('/\D/', '', $data['target_phone']);
                    if (str_starts_with($phone, '0')) {
                        $phone = '62'.substr($phone, 1);
                    }

                    if (strlen($phone) < 10 || ! str_starts_with($phone, '62')) {
                        Notification::make()
                            ->title('Format nomor tidak valid.')
                            ->body('Gunakan format 08xx atau 628xx.')
                            ->danger()
                            ->send();

                        return;
                    }

                    $event = $this->record->event_type;
                    $examples = collect($event->varExamples())->map(fn ($m) => $m[1])->all();
                    $message = $this->record->body;

                    foreach ($examples as $var => $val) {
                        $message = str_replace('{{'.$var.'}}', $val, $message);
                    }

                    $service = app(WaNotificationService::class);

                    $log = $service->dispatchDirect(
                        phone: $phone,
                        message: $message,
                        unitId: null,
                        triggerLabel: 'test_send',
                    );

                    $outcome = $service->describeOutcome($log);

                    if ($log) {
                        $log->update(['is_test' => true]);
                    }

                    if ($outcome['color'] === 'success') {
                        Redis::incr($rateKey);
                        Redis::expire($rateKey, 3600);

                        Notification::make()
                            ->title('Pesan uji dikirim ke '.$phone)
                            ->body('Cek Riwayat Pengiriman untuk status pengiriman.')
                            ->success()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title($outcome['title'])
                        ->status($outcome['color'])
                        ->send();
                }),
        ];
    }
}
