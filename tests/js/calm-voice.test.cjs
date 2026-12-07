const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const sandbox = { module: { exports: {} } };
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/calm-voice.js'), 'utf8'), sandbox);
const { pickVoice, englishVoices, friendlyName } = sandbox.module.exports;

const windows = [
    { name: 'Microsoft David - English (United States)', lang: 'en-US' },
    { name: 'Microsoft Zira - English (United States)', lang: 'en-US' },
    { name: 'Microsoft Aria Online (Natural) - English (United States)', lang: 'en-US' },
    { name: 'Microsoft Rosa Online (Natural) - English (Philippines)', lang: 'en-PH' },
    { name: 'Microsoft Angelo Online (Natural) - Filipino (Philippines)', lang: 'fil-PH' },
];

test('picks a natural voice instead of the robotic default', () => {
    assert.equal(pickVoice(windows).name, 'Microsoft Rosa Online (Natural) - English (Philippines)');
    assert.equal(pickVoice(windows.slice(0, 2)).name, 'Microsoft Zira - English (United States)');
    assert.equal(pickVoice([{ name: 'Google UK English Female', lang: 'en-GB' }, ...windows.slice(0, 2)]).name, 'Google UK English Female');
});

test('a chosen voice wins, and only English voices are offered', () => {
    assert.equal(pickVoice(windows, 'Microsoft David - English (United States)').name, 'Microsoft David - English (United States)');
    assert.equal(pickVoice(windows, 'No longer installed').name, 'Microsoft Rosa Online (Natural) - English (Philippines)');
    assert.ok(englishVoices(windows).every((v) => v.lang.startsWith('en')));
    assert.equal(englishVoices([{ name: 'Bad News', lang: 'en-US' }]).length, 0);
    assert.equal(pickVoice([]), null);
});

test('voice names are short and readable', () => {
    assert.equal(friendlyName(windows[2]), 'Aria · US · natural');
    assert.equal(friendlyName(windows[3]), 'Rosa · Philippines · natural');
    assert.equal(friendlyName({ name: 'Google UK English Female', lang: 'en-GB' }), 'UK English Female');
});
