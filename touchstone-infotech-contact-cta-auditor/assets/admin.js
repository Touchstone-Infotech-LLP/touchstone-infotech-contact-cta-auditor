/* global TSLG */
(() => {
    'use strict';
    const start = document.getElementById('tslg-start');
    const cancel = document.getElementById('tslg-cancel');
    const progress = document.getElementById('tslg-progress');
    if (!start || !cancel || !progress) return;
    let running = Boolean(TSLG.running), busy = false, timer, stopping = false;
    const controls = () => { start.disabled = running || busy; cancel.disabled = !running || busy; };
    const request = async operation => {
        const body = new URLSearchParams({action:'tslg_action', nonce:TSLG.nonce, operation});
        const response = await fetch(TSLG.url, {method:'POST', credentials:'same-origin', body});
        if (!response.ok) throw new Error('HTTP');
        const result = await response.json();
        if (!result.success) throw new Error('Request');
        return result.data;
    };
    const cycle = async operation => {
        if (busy) return;
        clearTimeout(timer); busy = true; controls();
        try {
            const state = await request(operation);
            running = state.running;
            progress.textContent = running ? `${TSLG.busy} ${state.scanned} / ${state.total}` : TSLG.idle;
            if (running && !stopping) timer = setTimeout(() => cycle('step'), 800);
            else if (!running && operation !== 'status') {
                const url = new URL(window.location.href);
                url.searchParams.delete('run'); url.searchParams.delete('pg');
                window.location.assign(url.toString());
            }
        } catch (error) {
            progress.textContent = TSLG.error;
            // Avoid hammering a server after a failed request. Cron remains the fallback.
        } finally { busy = false; stopping = false; controls(); }
    };
    start.addEventListener('click', () => cycle('start'));
    cancel.addEventListener('click', () => { if (window.confirm(TSLG.cancel)) { stopping = true; cycle('cancel'); } });
    controls(); if (running) cycle('step');
})();
