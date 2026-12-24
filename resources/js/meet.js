/*
 * Built-in video meeting page (/meet/{key}). The server decides who may join and returns a short-lived pass;
 * host actions (end, remove) also go through the server. The LiveKit secret never reaches this page.
 */
import { Room, RoomEvent, Track, ConnectionState, DisconnectReason, createLocalVideoTrack } from 'livekit-client';

const root = document.querySelector('[data-meet]');
if (root) {
  const $ = (sel, el = root) => el.querySelector(sel);
  const $$ = (sel, el = root) => Array.from(el.querySelectorAll(sel));
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const isHost = root.dataset.host === '1';
  const stages = { lobby: $('[data-stage="lobby"]'), room: $('[data-stage="room"]'), left: $('[data-stage="left"]') };
  const show = (name) => Object.entries(stages).forEach(([k, el]) => { if (el) el.hidden = k !== name; });
  const errorBox = $('[data-error]');
  const fail = (msg) => { if (errorBox) { errorBox.textContent = msg; errorBox.hidden = false; } };

  const post = async (url, body) => {
    const res = await fetch(url, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify(body || {}),
    });
    let data = {};
    try { data = await res.json(); } catch (e) { /* empty answer */ }
    return { ok: res.ok, status: res.status, data };
  };

  /* ---------- Too early: count down, then allow joining ---------- */
  const opensAt = Number(root.dataset.opensAt || 0);
  const joinBtn = $('[data-join]');
  if (opensAt && joinBtn) {
    const left = $('[data-countdown-left]');
    const tick = () => {
      const s = Math.max(0, Math.round(opensAt - Date.now() / 1000));
      if (s === 0) { joinBtn.disabled = false; const box = $('[data-countdown]'); if (box) box.textContent = 'You can join now.'; return; }
      const h = Math.floor(s / 3600); const m = Math.floor((s % 3600) / 60); const sec = s % 60;
      if (left) left.textContent = (h ? h + 'h ' : '') + m + 'm ' + String(sec).padStart(2, '0') + 's';
      window.setTimeout(tick, 1000);
    };
    tick();
  }

  /* ---------- Lobby: preview and device choice ---------- */
  const preview = $('[data-preview]');
  const camSelect = $('[data-device="videoinput"]');
  const micSelect = $('[data-device="audioinput"]');
  let previewTrack = null;
  let camAllowed = true;

  async function fillDevices() {
    for (const [kind, select] of [['videoinput', camSelect], ['audioinput', micSelect]]) {
      if (!select) continue;
      const devices = await Room.getLocalDevices(kind, false).catch(() => []);
      const current = select.value;
      select.replaceChildren(...devices.map((d, i) => {
        const o = document.createElement('option'); o.value = d.deviceId;
        o.textContent = d.label || (kind === 'videoinput' ? 'Camera ' : 'Microphone ') + (i + 1);
        return o;
      }));
      if (current) select.value = current;
    }
  }

  async function startPreview() {
    if (!preview) return;
    if (previewTrack) { previewTrack.stop(); previewTrack = null; }
    try {
      previewTrack = await createLocalVideoTrack(camSelect && camSelect.value ? { deviceId: camSelect.value } : {});
      previewTrack.attach(preview);
      $('[data-preview-off]').hidden = true;
      camAllowed = true;
    } catch (e) {
      camAllowed = false;
      $('[data-preview-off]').hidden = false;
      const help = $('[data-permission-help]'); if (help) help.hidden = false;
    }
    await fillDevices();
  }
  if (preview && joinBtn) {
    startPreview();
    camSelect?.addEventListener('change', startPreview);
  }

  /* ---------- The room ---------- */
  let room = null;
  const grid = $('[data-grid]');
  const tiles = new Map();
  const status = $('[data-status]');

  function tileFor(participant) {
    let tile = tiles.get(participant.identity);
    if (tile) return tile;
    tile = document.createElement('figure');
    tile.className = 'mt-tile';
    tile.dataset.identity = participant.identity;
    const video = document.createElement('video'); video.autoplay = true; video.playsInline = true; video.muted = participant.isLocal;
    const name = document.createElement('figcaption');
    name.textContent = (participant.name || participant.identity) + (participant.isLocal ? ' (you)' : '');
    const initials = document.createElement('span'); initials.className = 'mt-tile__initial'; initials.setAttribute('aria-hidden', 'true');
    initials.textContent = (participant.name || '?').trim().charAt(0).toUpperCase();
    tile.append(initials, video, name);
    grid.append(tile);
    tiles.set(participant.identity, tile);
    layout();
    return tile;
  }
  function dropTile(identity) { tiles.get(identity)?.remove(); tiles.delete(identity); layout(); }
  function layout() { grid.dataset.count = String(Math.min(tiles.size, 9)); renderPeople(); }

  function attach(track, participant) {
    if (track.kind === Track.Kind.Audio) {
      if (participant.isLocal) return;
      const el = track.attach(); el.dataset.identity = participant.identity; el.hidden = true; root.append(el);
      return;
    }
    const tile = tileFor(participant);
    if (track.source === Track.Source.ScreenShare) {
      tile.classList.add('is-screen');
    }
    track.attach(tile.querySelector('video'));
    tile.classList.add('has-video');
  }
  function detach(track, participant) {
    track.detach().forEach((el) => { if (el.tagName === 'AUDIO') el.remove(); });
    const tile = tiles.get(participant.identity);
    if (tile && track.kind === Track.Kind.Video) {
      const stillVideo = Array.from(participant.trackPublications.values()).some((p) => p.kind === Track.Kind.Video && p.track && !p.isMuted);
      if (!stillVideo) tile.classList.remove('has-video', 'is-screen');
    }
  }

  function setStatus(text) { if (status) status.textContent = text; }

  function renderPeople() {
    const list = $('[data-people-list]');
    if (!list || !room) return;
    list.replaceChildren(...Array.from(room.remoteParticipants.values()).map((p) => {
      const li = document.createElement('li');
      const name = document.createElement('span'); name.textContent = p.name || p.identity;
      li.append(name);
      if (isHost && p.identity.startsWith('guest-')) {
        const btn = document.createElement('button'); btn.type = 'button'; btn.className = 'btn btn--ghost';
        btn.textContent = 'Remove'; btn.setAttribute('aria-label', 'Remove ' + (p.name || p.identity));
        btn.addEventListener('click', async () => {
          if (!window.confirm('Remove ' + (p.name || 'this person') + ' from the meeting? Their link will stop working.')) return;
          btn.disabled = true;
          const res = await post(root.dataset.removeUrl, { identity: p.identity });
          if (!res.ok) { btn.disabled = false; window.alert(res.data.message || 'Could not remove them. Try again.'); }
        });
        li.append(btn);
      }
      return li;
    }));
  }

  /* ---------- Chat over LiveKit data messages, shown as plain text ---------- */
  const chatLog = $('[data-chat-log]');
  const unread = $('[data-unread]');
  let unreadCount = 0;
  const encoder = new TextEncoder(); const decoder = new TextDecoder();
  function addChat(name, text, mine) {
    const li = document.createElement('li');
    if (mine) li.className = 'is-mine';
    const who = document.createElement('strong'); who.textContent = name;
    const body = document.createElement('span'); body.textContent = text;
    li.append(who, body);
    chatLog.append(li); chatLog.scrollTop = chatLog.scrollHeight;
    if (!mine && $('[data-chat]').hidden) { unreadCount += 1; unread.textContent = String(unreadCount); unread.hidden = false; }
  }
  $('[data-chat-form]')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const input = $('#mt-chat-input');
    const text = input.value.trim().slice(0, 500);
    if (!text || !room) return;
    await room.localParticipant.publishData(encoder.encode(JSON.stringify({ type: 'chat', text })), { reliable: true });
    addChat('You', text, true);
    input.value = '';
  });

  async function join() {
    if (errorBox) errorBox.hidden = true;
    if (joinBtn) { joinBtn.disabled = true; joinBtn.textContent = 'Joining…'; }
    const res = await post(root.dataset.tokenUrl);
    if (!res.ok) {
      fail(res.data.message || 'Could not join. Please try again.');
      if (joinBtn) { joinBtn.disabled = res.status === 410; joinBtn.textContent = 'Join meeting'; }
      return;
    }
    const camId = camSelect?.value || undefined;
    const micId = micSelect?.value || undefined;
    if (previewTrack) { previewTrack.stop(); previewTrack = null; }

    room = new Room({ adaptiveStream: true, dynacast: true });
    room
      .on(RoomEvent.ParticipantConnected, (p) => { tileFor(p); })
      .on(RoomEvent.ParticipantDisconnected, (p) => { dropTile(p.identity); })
      .on(RoomEvent.TrackSubscribed, (track, _pub, p) => attach(track, p))
      .on(RoomEvent.TrackUnsubscribed, (track, _pub, p) => detach(track, p))
      .on(RoomEvent.LocalTrackPublished, (pub, p) => { if (pub.track) attach(pub.track, p); })
      .on(RoomEvent.LocalTrackUnpublished, (pub, p) => { if (pub.track) detach(pub.track, p); })
      .on(RoomEvent.TrackMuted, (pub, p) => { if (pub.kind === Track.Kind.Video) tiles.get(p.identity)?.classList.remove('has-video'); })
      .on(RoomEvent.TrackUnmuted, (pub, p) => { if (pub.kind === Track.Kind.Video) tiles.get(p.identity)?.classList.add('has-video'); })
      .on(RoomEvent.ActiveSpeakersChanged, (speakers) => {
        const ids = new Set(speakers.map((s) => s.identity));
        tiles.forEach((tile, id) => tile.classList.toggle('is-speaking', ids.has(id)));
      })
      .on(RoomEvent.Reconnecting, () => setStatus('Reconnecting…'))
      .on(RoomEvent.Reconnected, () => setStatus(''))
      .on(RoomEvent.DataReceived, (payload, p) => {
        try {
          const msg = JSON.parse(decoder.decode(payload));
          if (msg && msg.type === 'chat' && typeof msg.text === 'string') addChat(p?.name || 'Someone', msg.text.slice(0, 500), false);
        } catch (e) { /* not a chat message */ }
      })
      .on(RoomEvent.Disconnected, (reason) => {
        const left = {
          [DisconnectReason.ROOM_DELETED]: ['The meeting has ended', 'The host ended the meeting for everyone.', false],
          [DisconnectReason.PARTICIPANT_REMOVED]: ['You were removed from the meeting', 'The host removed you from this meeting.', false],
          [DisconnectReason.DUPLICATE_IDENTITY]: ['You joined from somewhere else', 'This meeting is open in another tab or device.', true],
        }[reason] || ['You left the meeting', 'You can rejoin while the meeting is on.', true];
        $('[data-left-title]').textContent = left[0];
        $('[data-left-text]').textContent = left[1];
        $('[data-rejoin]').hidden = !left[2];
        tiles.forEach((_t, id) => dropTile(id));
        $$('audio').forEach((a) => a.remove());
        show('left');
      });

    try {
      await room.connect(res.data.url, res.data.token);
      // Must run inside the click, or the browser blocks sound.
      await room.startAudio();
    } catch (e) {
      fail('Could not reach the video server. Check your connection and try again.');
      if (joinBtn) { joinBtn.disabled = false; joinBtn.textContent = 'Join meeting'; }
      return;
    }
    show('room');
    tileFor(room.localParticipant);
    room.remoteParticipants.forEach((p) => {
      tileFor(p);
      p.trackPublications.forEach((pub) => { if (pub.track && pub.isSubscribed) attach(pub.track, p); });
    });
    await room.localParticipant.setMicrophoneEnabled(true, micId ? { deviceId: micId } : undefined).catch(() => setToggle('mic', false));
    if (camAllowed) await room.localParticipant.setCameraEnabled(true, camId ? { deviceId: camId } : undefined).catch(() => setToggle('cam', false));
    else setToggle('cam', false);
    setStatus(room.state === ConnectionState.Connected ? '' : 'Connecting…');
  }

  function setToggle(kind, on) {
    const btn = $(`[data-toggle="${kind}"]`);
    if (!btn) return;
    btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    btn.textContent = { mic: on ? 'Mic on' : 'Mic off', cam: on ? 'Camera on' : 'Camera off', screen: on ? 'Stop sharing' : 'Share screen' }[kind];
  }
  $$('[data-toggle]').forEach((btn) => btn.addEventListener('click', async () => {
    if (!room) return;
    const kind = btn.dataset.toggle;
    const on = btn.getAttribute('aria-pressed') !== 'true';
    btn.disabled = true;
    try {
      if (kind === 'mic') await room.localParticipant.setMicrophoneEnabled(on);
      if (kind === 'cam') await room.localParticipant.setCameraEnabled(on);
      if (kind === 'screen') await room.localParticipant.setScreenShareEnabled(on, { audio: true });
      setToggle(kind, on);
    } catch (e) {
      setStatus(kind === 'screen' ? 'Screen sharing was not started.' : 'Your browser blocked the ' + (kind === 'mic' ? 'microphone.' : 'camera.'));
    } finally { btn.disabled = false; }
  }));
  $$('[data-panel]').forEach((btn) => btn.addEventListener('click', () => {
    const panel = $(`[data-${btn.dataset.panel}]`);
    panel.hidden = !panel.hidden;
    btn.setAttribute('aria-pressed', panel.hidden ? 'false' : 'true');
    if (btn.dataset.panel === 'chat' && !panel.hidden) { unreadCount = 0; unread.hidden = true; $('#mt-chat-input')?.focus(); }
  }));

  joinBtn?.addEventListener('click', join);
  $('[data-rejoin]')?.addEventListener('click', () => { show('lobby'); join(); });
  $('[data-leave]')?.addEventListener('click', () => room?.disconnect());
  const endBtn = $('[data-end]');
  endBtn?.addEventListener('click', async () => {
    if (!window.confirm('End the meeting for everyone? Everyone will be disconnected.')) return;
    endBtn.disabled = true;
    const res = await post(root.dataset.endUrl);
    if (!res.ok) { endBtn.disabled = false; setStatus(res.data.message || 'Could not end the meeting. Try again.'); }
  });
  window.addEventListener('beforeunload', () => { room?.disconnect(); previewTrack?.stop(); });
}
