// Voice call recording (Privacy Notice, Appendix Q). Runs in the Helper's browser: both voices are mixed
// into one track and sent to COMPASS in 10-second pieces, which the server encrypts before storing.
// Recording never interrupts the call: if this device cannot record, the call goes on and the reason is logged.

export const RECORDING_TYPES = ['audio/webm;codecs=opus', 'audio/ogg;codecs=opus', 'audio/mp4'];

export function pickRecordingType(MediaRecorderClass) {
    if (!MediaRecorderClass) return null;
    if (typeof MediaRecorderClass.isTypeSupported !== 'function') return 'audio/webm';
    return RECORDING_TYPES.find(type => MediaRecorderClass.isTypeSupported(type)) || null;
}

export class CallRecorder {
    // api: start(callId, mime) -> {recording_id, chunk_seconds}; unavailable(callId, reason); upload(recordingId, seq, blob)
    constructor(env, api) {
        this.env = env; this.api = api;
        this.callId = null; this.recorder = null; this.context = null;
        this.uploads = Promise.resolve(); this.failedUploads = 0;
    }

    get recording() { return !!this.recorder && this.recorder.state !== 'inactive'; }

    async start(callId, localStream, remoteStream) {
        if (this.callId === callId) return this.recording;
        this.stop();
        this.callId = callId;
        const type = pickRecordingType(this.env.MediaRecorder);
        const Context = this.env.AudioContext;
        if (!type || !Context) {
            this.callId = null;
            await this.api.unavailable(callId, 'This browser cannot record audio.').catch(() => {});
            return false;
        }
        let started;
        try { started = await this.api.start(callId, type); }
        catch (error) { if (this.callId === callId) this.callId = null; return false; }
        if (this.callId !== callId) return false;
        try {
            const context = new Context();
            const destination = context.createMediaStreamDestination();
            for (const stream of [localStream, remoteStream]) {
                if (stream?.getAudioTracks?.().length) context.createMediaStreamSource(stream).connect(destination);
            }
            const recorder = new this.env.MediaRecorder(destination.stream, {mimeType:type, audioBitsPerSecond:32000});
            // Each recording counts its own pieces, so a late last piece never collides with the next recording.
            let seq = 0;
            const recordingId = started.recording_id;
            recorder.ondataavailable = event => { if (event.data && event.data.size) this.send(recordingId, seq++, event.data); };
            this.context = context; this.recorder = recorder;
            recorder.start(Math.max(1, Number(started.chunk_seconds) || 10) * 1000);
            Promise.resolve(context.resume?.()).catch(() => {});
            return true;
        } catch (error) {
            this.stop();
            await this.api.unavailable(callId, String(error?.message || 'Recording could not start.')).catch(() => {});
            return false;
        }
    }

    // Pieces go one at a time, in order, with two retries for network or server hiccups.
    send(recordingId, seq, blob) {
        this.uploads = this.uploads.then(async () => {
            for (let attempt = 0; attempt < 3; attempt++) {
                try { await this.api.upload(recordingId, seq, blob); return; }
                catch (error) {
                    if (error?.status && error.status < 500 && error.status !== 429) break;
                    if (attempt < 2) await new Promise(resolve => this.env.setTimeout(resolve, 1000 * (attempt + 1)));
                }
            }
            this.failedUploads++;
        });
        return this.uploads;
    }

    // Stopping asks the recorder for its last piece, which still uploads after the call ends.
    stop() {
        const recorder = this.recorder, context = this.context;
        this.recorder = null; this.context = null; this.callId = null;
        if (recorder && recorder.state !== 'inactive') { try { recorder.stop(); } catch { /* already stopped */ } }
        if (context) this.env.setTimeout(() => { try { context.close?.(); } catch { /* closed */ } }, 1500);
    }
}
