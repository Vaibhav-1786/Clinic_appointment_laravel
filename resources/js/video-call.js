// Milestone 11 video consultation (browser). Signalling = short polling (~1 s) against the server; media is peer-to-peer WebRTC and is never recorded.
// Nothing here is kept in browser storage and no SDP/ICE data is written to the console.

/** The doctor makes the offer, once, when the patient is present and no offer is outstanding. */
export function shouldOffer(role, peerPresent, offered) {
    return role === 'doctor' && peerPresent === true && offered === false;
}

/** Keep only well-formed signals from the server and the highest id seen. */
export function nextCursor(cursor, signals) {
    return signals.reduce((m, s) => (Number.isInteger(s.id) && s.id > m ? s.id : m), cursor);
}

export function isTerminalState(state) {
    return ['ended', 'too_late', 'forbidden', 'not_online', 'appointment_not_open'].includes(state);
}

function init() {
    const root = document.getElementById('cc-video');
    if (!root) return;
    const t = JSON.parse(document.getElementById('cc-video-i18n').textContent);
    const el = (id) => document.getElementById(id);
    const statusEl = el('cc-video-status'), errEl = el('cc-video-error');
    const joinBtn = el('cc-join'), muteBtn = el('cc-mute'), camBtn = el('cc-camera'), leaveBtn = el('cc-leave'), endBtn = el('cc-end');
    const role = root.dataset.role, pollMs = Math.max(500, parseInt(root.dataset.poll, 10) || 1000);
    const headers = { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': root.dataset.token, 'X-Requested-With': 'XMLHttpRequest' };
    let pc = null, stream = null, cursor = 0, timer = null, offered = false, joined = false, pendingIce = [], remoteSet = false, stopped = false, tick = 0, busy = false;

    const say = (k) => { statusEl.textContent = t[k] || k; };
    const fail = (k) => { errEl.textContent = t[k] || k; };
    const post = (url, body) => fetch(url, { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers, body: JSON.stringify(body || {}) });
    const get = (url) => fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
    const send = (type, payload) => post(root.dataset.signal, { type, payload: JSON.stringify(payload) }).catch(() => {});

    function newPeer(iceServers) {
        pc = new RTCPeerConnection({ iceServers });
        remoteSet = false; pendingIce = []; offered = false;
        stream.getTracks().forEach((tr) => pc.addTrack(tr, stream));
        pc.onicecandidate = (e) => { if (e.candidate) send('ice-candidate', e.candidate.toJSON()); };
        pc.ontrack = (e) => { el('cc-remote').srcObject = e.streams[0]; };
        pc.onconnectionstatechange = () => {
            if (pc.connectionState === 'connected') say('st_connected');
            else if (pc.connectionState === 'connecting') say('st_connecting');
            else if (pc.connectionState === 'failed') say('st_failed');
        };
    }

    async function applyIce() { for (const c of pendingIce.splice(0)) { try { await pc.addIceCandidate(c); } catch (e) { /* stale candidate */ } } }

    async function handle(s) {
        let data; try { data = JSON.parse(s.payload); } catch (e) { return; }
        if (s.type === 'leave') { resetPeer(); say('st_peer_left'); return; }
        if (!pc) return;
        if (s.type === 'offer' && role === 'patient') {
            await pc.setRemoteDescription(data); remoteSet = true; await applyIce();
            const ans = await pc.createAnswer(); await pc.setLocalDescription(ans);
            await send('answer', { type: 'answer', sdp: ans.sdp }); say('st_connecting');
        } else if (s.type === 'answer' && role === 'doctor') {
            await pc.setRemoteDescription(data); remoteSet = true; await applyIce();
        } else if (s.type === 'ice-candidate') {
            if (remoteSet) { try { await pc.addIceCandidate(data); } catch (e) { /* ignore */ } } else pendingIce.push(data);
        }
    }

    let ice = [];
    function resetPeer() { if (pc) { pc.close(); } el('cc-remote').srcObject = null; if (stream) newPeer(ice); }

    async function loop() {
        if (stopped || busy) return; busy = true;
        try {
            tick++;
            const r = await get(root.dataset.signals + '?after=' + cursor);
            const j = await r.json();
            if (!j.ok) { if (isTerminalState(j.error)) { finish(j.error === 'ended' ? 'st_ended' : 'err_' + j.error); } return; }
            for (const s of j.signals) { await handle(s); }
            cursor = nextCursor(cursor, j.signals);
            if (tick % 2 === 0) {
                const st = await (await get(root.dataset.base)).json();
                if (st.ended) { finish('st_ended'); return; }
                if (shouldOffer(role, st.peer_present, offered) && pc) {
                    offered = true; const off = await pc.createOffer(); await pc.setLocalDescription(off);
                    await send('offer', { type: 'offer', sdp: off.sdp }); say('st_connecting');
                } else if (!st.peer_present && !offered && pc && pc.connectionState !== 'connected') say('st_waiting');
            }
        } catch (e) { /* transient network error: try again on the next tick */ } finally { busy = false; }
    }

    function stopMedia() { if (stream) { stream.getTracks().forEach((tr) => tr.stop()); stream = null; } if (pc) { pc.close(); pc = null; } el('cc-local').srcObject = null; el('cc-remote').srcObject = null; }
    function finish(k) { stopped = true; clearInterval(timer); stopMedia(); [muteBtn, camBtn, leaveBtn, endBtn, joinBtn].forEach((b) => b && (b.disabled = true)); if (k.startsWith('err_') || k === 'st_ended') say(k); else say(k); }

    joinBtn.addEventListener('click', async () => {
        errEl.textContent = ''; joinBtn.disabled = true; say('st_joining');
        if (!navigator.mediaDevices || !window.RTCPeerConnection) { fail('no_media'); joinBtn.disabled = false; return; }
        try { stream = await navigator.mediaDevices.getUserMedia({ audio: true, video: true }); }
        catch (e) { fail(e && e.name === 'NotAllowedError' ? 'perm_denied' : 'no_media'); say('st_ready'); joinBtn.disabled = false; return; }
        el('cc-local').srcObject = stream;
        const r = await post(root.dataset.join); const j = await r.json().catch(() => ({}));
        if (!r.ok || !j.ok) { stopMedia(); fail('err_' + (j.error || 'forbidden')); say('st_idle'); joinBtn.disabled = false; return; }
        ice = j.ice_servers || []; cursor = j.cursor || 0; joined = true; stopped = false;
        newPeer(ice); say('st_waiting');
        muteBtn.disabled = camBtn.disabled = leaveBtn.disabled = false; if (endBtn) endBtn.disabled = false;
        timer = setInterval(loop, pollMs);
    });

    function toggle(btn, kind) {
        btn.addEventListener('click', () => {
            if (!stream) return; const on = btn.getAttribute('aria-pressed') !== 'true';
            stream.getTracks().filter((x) => x.kind === kind).forEach((x) => { x.enabled = !on; });
            btn.setAttribute('aria-pressed', String(on)); btn.textContent = on ? btn.dataset.off : btn.dataset.on;
        });
    }
    toggle(muteBtn, 'audio'); toggle(camBtn, 'video');

    leaveBtn.addEventListener('click', async () => { await post(root.dataset.leave).catch(() => {}); finish('st_left'); joinBtn.disabled = false; stopped = false; });
    if (endBtn) endBtn.addEventListener('click', async () => { await post(root.dataset.end).catch(() => {}); finish('st_ended'); });
    window.addEventListener('pagehide', () => { if (joined && !stopped) { fetch(root.dataset.leave, { method: 'POST', keepalive: true, credentials: 'same-origin', headers }).catch(() => {}); } });

    get(root.dataset.base).then((r) => r.json()).then((st) => {
        if (st.state === 'ready') { say('st_ready'); joinBtn.disabled = false; }
        else { say('st_idle'); fail(st.state === 'too_early' ? 'err_too_early' : st.state === 'too_late' ? 'err_too_late' : 'err_' + st.state); }
    }).catch(() => say('st_idle'));
}

if (typeof document !== 'undefined') document.addEventListener('DOMContentLoaded', init);
