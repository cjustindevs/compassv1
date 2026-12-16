// Events with broadcastAs() are sent under that short name. Laravel Echo adds "App\Events\" to a
// listened name unless it starts with ".", so such listeners must use ".Name" or they never fire.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const root = path.join(__dirname, '..', '..');
const shortNames = new Set();
for (const file of fs.readdirSync(path.join(root, 'app', 'Events'))) {
    const source = fs.readFileSync(path.join(root, 'app', 'Events', file), 'utf8');
    const match = source.match(/function broadcastAs\(\)[^{]*\{\s*return\s+'([^']+)'/);
    if (match) shortNames.add(match[1]);
}

const scripts = ['resources/js', 'public/js'].flatMap((dir) => fs.readdirSync(path.join(root, dir))
    .filter((name) => /\.(c|m)?js$/.test(name)).map((name) => path.join(dir, name)));

test('the short-named events were found', () => {
    assert.ok(shortNames.has('MessageSent') && shortNames.has('CaseDeclined'));
});

test('every listener for a short-named event starts with a dot', () => {
    const wrong = [];
    for (const script of scripts) {
        const source = fs.readFileSync(path.join(root, script), 'utf8');
        for (const [, name] of source.matchAll(/\.listen\(\s*'([^']+)'/g)) {
            if (shortNames.has(name)) wrong.push(`${script}: listen('${name}') should be listen('.${name}')`);
        }
    }
    assert.deepStrictEqual(wrong, []);
});
