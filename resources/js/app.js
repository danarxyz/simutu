import './loading';
import simutuPush from './push';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('simutuPush', simutuPush);
});

document.addEventListener('livewire:init', () => {
    Livewire.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            if (status === 401) {
                preventDefault();
                window.dispatchEvent(new CustomEvent('livewire-session-expired'));
            }
        });
    });
});
