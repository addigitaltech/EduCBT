// The live examination screen (Phase 4). The server holds the questions, the clock and the answers:
// this script only shows them, counts down from the server's remaining time, and sends answers back.
// Answers are queued in the browser (and kept in localStorage), so a dropped connection loses nothing.

const root = document.getElementById('exam-root');

if (root) {
    const cfg = root.dataset;
    const $ = (id) => document.getElementById(id);
    const qs = { nav: $('exam-nav'), body: $('exam-question'), timer: $('exam-timer'), save: $('exam-save'), banner: $('exam-banner'), flag: $('exam-flag') };
    const queueKey = `exam:${cfg.attempt}:queue`;
    const headers = { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' };

    let state = null;
    let index = 0;
    let endsAt = 0;
    let queue = [];
    let flushing = false;
    let stopped = false;
    let offlineLogged = false;
    let warned = new Set();
    const timers = {};

    try { queue = JSON.parse(localStorage.getItem(queueKey) || '[]'); } catch { queue = []; }

    const persist = () => { try { localStorage.setItem(queueKey, JSON.stringify(queue)); } catch { /* storage may be unavailable */ } };
    const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => { const r = (Math.random() * 16) | 0; return (c === 'x' ? r : (r & 3) | 8).toString(16); }));
    const say = (text) => { qs.save.textContent = text; };
    const banner = (text, hard = false) => { qs.banner.hidden = !text; qs.banner.textContent = text || ''; if (hard) { stopped = true; } };

    async function api(method, url, body) {
        const res = await fetch(url, { method, headers, credentials: 'same-origin', body: body ? JSON.stringify(body) : undefined });
        let json = null;
        try { json = await res.json(); } catch { /* not json */ }
        return { ok: res.ok, status: res.status, json };
    }

    const event = (type, payload) => {
        if (stopped) { return; }
        api('POST', cfg.eventUrl, { type, client_event_id: uuid(), client_time: new Date().toISOString(), payload }).catch(() => {});
    };

    const syncClock = (seconds) => { endsAt = Date.now() + seconds * 1000; };
    const fmt = (s) => { const h = Math.floor(s / 3600); const m = Math.floor((s % 3600) / 60); const x = s % 60; return (h ? `${h}:${String(m).padStart(2, '0')}` : String(m)) + ':' + String(x).padStart(2, '0'); };

    function finishedRedirect() { window.location.href = cfg.completeUrl; }

    // ---- sending answers -------------------------------------------------------------
    function enqueue(questionUuid, payload) {
        queue.push({ q: questionUuid, payload });
        persist();
        flush();
    }

    async function flush() {
        if (flushing || stopped) { return; }
        flushing = true;
        say('Saving…');
        let delay = 2000;

        while (queue.length && !stopped) {
            const item = queue[0];
            let res;
            try {
                res = await api('PUT', `${cfg.answerUrl}/${item.q}`, item.payload);
            } catch {
                say('Not saved yet. Waiting for the connection…');
                if (!offlineLogged) { offlineLogged = true; }
                await new Promise((r) => setTimeout(r, delay));
                delay = Math.min(delay * 2, 15000);
                continue;
            }

            if (res.ok) {
                if (offlineLogged) { offlineLogged = false; event('connection_restored'); }
                queue.shift();
                persist();
                if (res.json?.remaining_seconds !== undefined) { syncClock(res.json.remaining_seconds); }
                delay = 2000;
            } else if (res.status === 409) {
                const reason = res.json?.reason;
                banner(res.json?.message || 'This examination can no longer be changed.', true);
                if (reason === 'finished' || reason === 'expired') { setTimeout(finishedRedirect, 1500); }
                flushing = false;
                return;
            } else if (res.status === 422 || res.status === 404) {
                queue.shift(); // a bad item must not block the rest
                persist();
            } else {
                say('Not saved yet. Trying again…');
                await new Promise((r) => setTimeout(r, delay));
                delay = Math.min(delay * 2, 15000);
            }
        }

        flushing = false;
        if (!stopped) { say(queue.length ? 'Saving…' : 'All answers saved'); }
    }

    const nextSeq = (q) => { q.answer.client_seq += 1; return q.answer.client_seq; };

    // ---- drawing ---------------------------------------------------------------------
    function isAnswered(q) { return !!(q.answer.selected_option_uuid || (q.answer.answer_text && q.answer.answer_text.trim())); }

    function drawNav() {
        qs.nav.innerHTML = '';
        state.questions.forEach((q, i) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.textContent = String(q.position);
            b.className = (isAnswered(q) ? 'is-answered ' : '') + (q.answer.is_flagged ? 'is-flagged' : '');
            b.setAttribute('aria-label', `Question ${q.position}${isAnswered(q) ? ', answered' : ', not answered'}${q.answer.is_flagged ? ', flagged' : ''}`);
            if (i === index) { b.setAttribute('aria-current', 'true'); }
            b.addEventListener('click', () => { index = i; draw(); });
            qs.nav.appendChild(b);
        });
    }

    function draw() {
        const q = state.questions[index];
        drawNav();
        qs.flag.setAttribute('aria-pressed', String(q.answer.is_flagged));
        qs.flag.textContent = q.answer.is_flagged ? 'Remove flag' : 'Flag for review';
        $('exam-prev').disabled = index === 0;
        $('exam-next').disabled = index === state.questions.length - 1;

        const stemPics = q.media.filter((m) => m.role === 'stem').map((m) => `<figure class="q-media"><img src="${m.url}" alt="${(m.alt || '').replace(/"/g, '&quot;')}"></figure>`).join('');
        let html = `<h2 class="muted">Question ${q.position} of ${state.questions.length} · ${q.max_marks} ${q.max_marks === 1 ? 'mark' : 'marks'}</h2><div class="q-text q-html" data-math>${q.stem}</div>${stemPics}`;

        if (q.type === 'theory') {
            html += `<label for="exam-text" class="muted">Your answer</label><textarea id="exam-text" rows="10" style="width:100%">${(q.answer.answer_text || '').replace(/&/g, '&amp;').replace(/</g, '&lt;')}</textarea>`;
        } else {
            html += '<div role="radiogroup" aria-label="Options">' + q.options.map((o) => {
                const pic = q.media.filter((m) => m.role === 'option' && m.option_uuid === o.uuid).map((m) => `<img src="${m.url}" alt="${(m.alt || '').replace(/"/g, '&quot;')}" style="max-height:8rem">`).join('');
                const on = q.answer.selected_option_uuid === o.uuid;
                return `<label class="exam-choice${on ? ' is-selected' : ''}"><input type="radio" name="opt" value="${o.uuid}"${on ? ' checked' : ''}><span class="q-label" aria-hidden="true">${o.label}</span><span class="q-html" data-math>${o.content}${pic}</span></label>`;
            }).join('') + '</div>';
        }

        qs.body.innerHTML = html;
        qs.body.querySelectorAll('[data-math]').forEach((n) => { delete n.dataset.mathDone; });
        window.renderMath?.(qs.body);

        qs.body.querySelectorAll('input[name="opt"]').forEach((r) => r.addEventListener('change', () => {
            q.answer.selected_option_uuid = r.value;
            enqueue(q.uuid, { client_seq: nextSeq(q), selected_option_uuid: r.value });
            draw();
        }));

        const text = $('exam-text');
        if (text) {
            text.addEventListener('input', () => {
                q.answer.answer_text = text.value;
                clearTimeout(timers[q.uuid]);
                timers[q.uuid] = setTimeout(() => enqueue(q.uuid, { client_seq: nextSeq(q), answer_text: text.value }), 800);
                drawNav();
            });
            text.addEventListener('blur', () => { clearTimeout(timers[q.uuid]); if (q.answer.answer_text !== undefined) { enqueue(q.uuid, { client_seq: nextSeq(q), answer_text: text.value }); } });
        }
    }

    // ---- timer -----------------------------------------------------------------------
    function tick() {
        if (!state) { return; }
        const left = Math.max(0, Math.round((endsAt - Date.now()) / 1000));
        qs.timer.textContent = fmt(left);
        qs.timer.classList.toggle('is-low', left <= 300);
        qs.timer.setAttribute('aria-label', `Time left ${fmt(left)}`);

        (state.attempt.warning_minutes || []).forEach((m) => {
            if (left <= m * 60 && left > 0 && !warned.has(m)) {
                warned.add(m);
                banner(`${m} ${m === 1 ? 'minute' : 'minutes'} left. Your answers are saved as you go.`);
                event('warning_shown', { minutes: m });
                setTimeout(() => { if (!stopped) { banner(''); } }, 8000);
            }
        });

        if (left === 0 && !stopped) { submit(true); }
    }

    // ---- handing in ------------------------------------------------------------------
    async function submit(timeUp = false) {
        if (stopped && !timeUp) { return; }
        const unanswered = state.questions.filter((q) => !isAnswered(q)).length;
        const flagged = state.questions.filter((q) => q.answer.is_flagged).length;

        if (!timeUp) {
            const note = (unanswered ? `${unanswered} ${unanswered === 1 ? 'question is' : 'questions are'} not answered. ` : '') + (flagged ? `${flagged} flagged. ` : '');
            if (!window.confirm(`${note}Hand in your answers now? You cannot change them afterwards.`)) { return; }
        }

        stopped = false;
        await flush();
        say('Handing in…');
        const res = await api('POST', cfg.submitUrl).catch(() => null);

        if (res && (res.ok || res.status === 409)) {
            stopped = true;
            localStorage.removeItem(queueKey);
            window.location.href = res.json?.redirect || cfg.completeUrl;
        } else {
            say('Could not hand in. Check your connection and try again.');
        }
    }

    // ---- start -----------------------------------------------------------------------
    async function load() {
        const res = await api('GET', cfg.stateUrl).catch(() => null);

        if (!res || !res.ok) { say('Could not load. Check your connection and reload the page.'); return; }

        state = res.json;
        if (state.attempt.finished) { finishedRedirect(); return; }
        syncClock(state.attempt.remaining_seconds);
        if (queue.length) { /* answers saved on this device but not yet sent */ }
        draw();
        say(queue.length ? 'Saving…' : 'All answers saved');
        flush();
        setInterval(tick, 1000);
        tick();

        // Pick up changes made by the school (extra time, the exam being ended) every minute.
        setInterval(async () => {
            const r = await api('GET', cfg.stateUrl).catch(() => null);
            if (r?.ok) {
                if (r.json.attempt.finished) { finishedRedirect(); return; }
                syncClock(r.json.attempt.remaining_seconds);
            }
        }, 60000);
    }

    $('exam-prev').addEventListener('click', () => { if (index > 0) { index -= 1; draw(); } });
    $('exam-next').addEventListener('click', () => { if (index < state.questions.length - 1) { index += 1; draw(); } });
    $('exam-submit').addEventListener('click', () => submit(false));
    qs.flag.addEventListener('click', () => {
        const q = state.questions[index];
        q.answer.is_flagged = !q.answer.is_flagged;
        enqueue(q.uuid, { client_seq: nextSeq(q), is_flagged: q.answer.is_flagged });
        draw();
    });

    document.addEventListener('visibilitychange', () => event(document.hidden ? 'focus_lost' : 'focus_regained'));
    window.addEventListener('offline', () => { say('No connection. Keep answering: your answers will be sent when it returns.'); event('connection_lost'); });
    window.addEventListener('online', () => { event('connection_restored'); flush(); });
    window.addEventListener('beforeunload', (e) => { if (queue.length) { e.preventDefault(); e.returnValue = ''; } });

    load();
}
