import test from 'node:test';
import assert from 'node:assert/strict';
import { keyboardTooltips } from '../../resources/js/chart-keyboard.mjs';

function fakeChart(labels, datasets) {
    const calls = [];
    return {
        calls,
        data: { labels, datasets },
        chartArea: { left: 0, right: 200, top: 0, bottom: 100 },
        isDatasetVisible: () => true,
        setActiveElements(active) { calls.push(['active', active]); },
        tooltip: { setActiveElements(active) { calls.push(['tooltip', active]); } },
        update() {},
    };
}

function fakeCanvas() {
    const listeners = {};
    return {
        dataset: {},
        addEventListener(type, fn) { listeners[type] = fn; },
        press(key) { let prevented = false; listeners.keydown({ key, preventDefault: () => { prevented = true; } }); return prevented; },
        blur() { listeners.blur(); },
    };
}

const lastTooltip = (chart) => chart.calls.filter(([kind]) => kind === 'tooltip').at(-1)[1];

test('the chart becomes focusable and arrow keys step through the points', () => {
    const chart = fakeChart(['Jan', 'Feb', 'Mar'], [{ data: [1, 2, 3] }, { data: [4, null, 6] }]);
    const canvas = fakeCanvas();
    keyboardTooltips(chart, canvas);
    assert.equal(canvas.tabIndex, 0);
    assert.equal(canvas.press('ArrowRight'), true);
    assert.deepEqual(lastTooltip(chart), [{ datasetIndex: 0, index: 0 }, { datasetIndex: 1, index: 0 }]);
    canvas.press('ArrowRight');
    // A missing value is skipped, so the tooltip only lists the series that has a number.
    assert.deepEqual(lastTooltip(chart), [{ datasetIndex: 0, index: 1 }]);
    canvas.press('ArrowLeft');
    canvas.press('ArrowLeft');
    assert.deepEqual(lastTooltip(chart)[0], { datasetIndex: 0, index: 2 });
    canvas.press('Home');
    assert.equal(lastTooltip(chart)[0].index, 0);
    canvas.press('End');
    assert.equal(lastTooltip(chart)[0].index, 2);
});

test('Escape and leaving the chart close the tooltip; other keys are left alone', () => {
    const chart = fakeChart(['A', 'B'], [{ data: [5, 7] }]);
    const canvas = fakeCanvas();
    keyboardTooltips(chart, canvas);
    canvas.press('ArrowRight');
    canvas.press('Escape');
    assert.deepEqual(lastTooltip(chart), []);
    assert.equal(canvas.press('Tab'), false);
    canvas.press('ArrowRight');
    canvas.blur();
    assert.deepEqual(lastTooltip(chart), []);
});

test('it is wired only once per canvas', () => {
    const chart = fakeChart(['A'], [{ data: [1] }]);
    const canvas = fakeCanvas();
    keyboardTooltips(chart, canvas);
    canvas.dataset.keyboardTooltips = '1';
    let added = 0;
    canvas.addEventListener = () => { added += 1; };
    keyboardTooltips(chart, canvas);
    assert.equal(added, 0);
});
