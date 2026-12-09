let chartPromise;

window.simutuLoadChart = () => {
    chartPromise ??= import('chart.js/auto').then(({ default: Chart }) => {
        window.Chart = Chart;

        return Chart;
    });

    return chartPromise;
};
