import Chart from 'chart.js/auto';

window.Chart = Chart;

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
