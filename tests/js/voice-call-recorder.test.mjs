import test from 'node:test';
import assert from 'node:assert/strict';
import {CallRecorder, pickRecordingType} from '../../resources/js/voice-call-recorder.mjs';

class FakeRecorder {
    static supported = ['audio/webm;codecs=opus'];
    static isTypeSupported(type) { return FakeRecorder.supported.includes(type); }
    constructor(stream, options) { this.stream = stream; this.options = options; this.state = 'inactive'; FakeRecorder.last = this; }
    start(timeslice) { this.timeslice = timeslice; this.state = 'recording'; }
    stop() { this.state = 'inactive'; this.ondataavailable?.({data:{size:3, name:'last'}}); }
}

class FakeContext {
    constructor() { this.sources = []; this.closed = false; }
    createMediaStreamDestination() { return {stream:'mixed'}; }
    createMediaStreamSource(stream) { this.sources.push(stream); return {connect() {}}; }
    resume() { return Promise.resolve(); }
    close() { this.closed = true; }
}

const stream = name => ({name, getAudioTracks: () => [{}]});
const env = (overrides = {}) => ({MediaRecorder:FakeRecorder, AudioContext:FakeContext, setTimeout:(fn) => { fn(); return 1; }, ...overrides});

function api() {
    const calls = {start:[], unavailable:[], upload:[]};
    return {calls,
        start: async (callId, mime) => { calls.start.push([callId, mime]); return {recording_id:'rec-1', chunk_seconds:10}; },
        unavailable: async (callId, reason) => { calls.unavailable.push([callId, reason]); },
        upload: async (id, seq, blob) => { calls.upload.push([id, seq, blob.name]); }};
}

test('picks the first recording format the browser supports', () => {
    assert.equal(pickRecordingType(FakeRecorder), 'audio/webm;codecs=opus');
    assert.equal(pickRecordingType({isTypeSupported: type => type === 'audio/mp4'}), 'audio/mp4');
    assert.equal(pickRecordingType({isTypeSupported: () => false}), null);
    assert.equal(pickRecordingType(undefined), null);
});

test('mixes both voices into one 10-second-piece recording and uploads pieces in order', async () => {
    const server = api();
    const recorder = new CallRecorder(env(), server);
    assert.equal(await recorder.start('call-1', stream('local'), stream('remote')), true);
    assert.deepEqual(server.calls.start, [['call-1', 'audio/webm;codecs=opus']]);
    const media = FakeRecorder.last;
    assert.equal(media.timeslice, 10000);
    assert.equal(media.options.audioBitsPerSecond, 32000);
    assert.equal(recorder.context.sources.length, 2);
    // The same call is not started twice.
    assert.equal(await recorder.start('call-1', stream('local'), stream('remote')), true);
    assert.equal(server.calls.start.length, 1);

    media.ondataavailable({data:{size:5, name:'a'}});
    media.ondataavailable({data:{size:0, name:'empty'}});
    media.ondataavailable({data:{size:5, name:'b'}});
    recorder.stop();
    await recorder.uploads;
    assert.deepEqual(server.calls.upload, [['rec-1', 0, 'a'], ['rec-1', 1, 'b'], ['rec-1', 2, 'last']]);
    assert.equal(recorder.recording, false);
});

test('a device that cannot record says why and the call goes on', async () => {
    const server = api();
    assert.equal(await new CallRecorder(env({MediaRecorder:undefined}), server).start('call-2', stream('l'), stream('r')), false);
    assert.deepEqual(server.calls.unavailable, [['call-2', 'This browser cannot record audio.']]);
    assert.equal(server.calls.start.length, 0);

    const refused = api();
    refused.start = async () => { throw Object.assign(new Error('consent'), {status:409}); };
    const recorder = new CallRecorder(env(), refused);
    assert.equal(await recorder.start('call-3', stream('l'), stream('r')), false);
    assert.equal(recorder.callId, null);
});

test('retries server hiccups but not refusals', async () => {
    let attempts = 0;
    const flaky = api();
    flaky.upload = async () => { attempts++; if (attempts < 3) throw Object.assign(new Error('busy'), {status:503}); };
    const recorder = new CallRecorder(env(), flaky);
    await recorder.send('rec-1', 0, {name:'a'});
    assert.equal(attempts, 3);
    assert.equal(recorder.failedUploads, 0);

    let refusals = 0;
    const refusing = api();
    refusing.upload = async () => { refusals++; throw Object.assign(new Error('no'), {status:409}); };
    const other = new CallRecorder(env(), refusing);
    await other.send('rec-1', 0, {name:'a'});
    assert.equal(refusals, 1);
    assert.equal(other.failedUploads, 1);
});
