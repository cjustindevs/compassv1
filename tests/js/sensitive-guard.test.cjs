const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

// The browser script exports its pure helpers when a CommonJS `module` is present.
const sandbox = { module: { exports: {} } };
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/sensitive-guard.js'), 'utf8'), sandbox);
const { screenshotKind, watermarkImage } = sandbox.module.exports;

test('Print Screen and Mac screenshot shortcuts count as screenshot keys', () => {
    assert.equal(screenshotKind({ key: 'PrintScreen' }), 'screenshot_key');
    assert.equal(screenshotKind({ key: '', code: 'PrintScreen' }), 'screenshot_key');
    assert.equal(screenshotKind({ key: '4', metaKey: true, shiftKey: true }), 'screenshot_key');
    assert.equal(screenshotKind({ key: 'S', metaKey: true, shiftKey: true }), 'screenshot_key');
});

test('Ctrl+P and Cmd+P count as print attempts; ordinary typing does not', () => {
    assert.equal(screenshotKind({ key: 'p', ctrlKey: true }), 'print');
    assert.equal(screenshotKind({ key: 'P', metaKey: true }), 'print');
    assert.equal(screenshotKind({ key: 'p' }), null);
    assert.equal(screenshotKind({ key: 'P', ctrlKey: true, shiftKey: true }), null);
    assert.equal(screenshotKind({ key: '4', shiftKey: true }), null);
});

test('watermark text is escaped inside the SVG', () => {
    const image = decodeURIComponent(watermarkImage('Ana <b>&</b> · Helper'));
    assert.match(image, /Ana &lt;b&gt;&amp;&lt;\/b&gt; · Helper/);
    assert.doesNotMatch(image, /<b>/);
});
