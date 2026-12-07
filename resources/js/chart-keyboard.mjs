// Keyboard tooltips: focus the chart, then use the arrow keys (Home / End jump, Escape closes).
export function keyboardTooltips(chart, canvas) {
    if (!canvas || canvas.dataset.keyboardTooltips) return;
    canvas.dataset.keyboardTooltips = '1';
    canvas.tabIndex = 0;
    let index = -1;
    const clear = () => {
        index = -1;
        chart.setActiveElements([]);
        chart.tooltip?.setActiveElements([], { x: 0, y: 0 });
        chart.update('none');
    };
    canvas.addEventListener('keydown', (event) => {
        const count = chart.data.labels?.length || 0;
        if (!count) return;
        const moves = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 };
        if (event.key in moves) index = index < 0 ? 0 : (index + moves[event.key] + count) % count;
        else if (event.key === 'Home') index = 0;
        else if (event.key === 'End') index = count - 1;
        else if (event.key === 'Escape') { clear(); return; }
        else return;
        event.preventDefault();
        const active = chart.data.datasets
            .map((dataset, datasetIndex) => ({ datasetIndex, index, value: dataset.data?.[index] }))
            .filter(({ datasetIndex, value }) => value !== null && value !== undefined && chart.isDatasetVisible(datasetIndex))
            .map(({ datasetIndex }) => ({ datasetIndex, index }));
        const area = chart.chartArea || { left: 0, right: 0, top: 0, bottom: 0 };
        chart.setActiveElements(active);
        chart.tooltip?.setActiveElements(active, { x: (area.left + area.right) / 2, y: (area.top + area.bottom) / 2 });
        chart.update('none');
    });
    canvas.addEventListener('blur', clear);
}
