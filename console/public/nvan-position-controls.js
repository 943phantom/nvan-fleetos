(function () {
    'use strict';

    const BAR_ID = 'fb-trip-pos-controls';
    const ROUTE_RE = /\/fleet-ops\/(?:(?:operations\/)?orders\/(?:view|details)\/([a-zA-Z0-9_-]+)|(order_[a-zA-Z0-9_-]+))/;
    let lastOrderId = null;
    let currentState = null;

    function getAuthHeaders() {
        const headers = { Accept: 'application/json', 'Content-Type': 'application/json' };
        try {
            const raw = localStorage.getItem('ember_simple_auth-session');
            if (raw) {
                const parsed = JSON.parse(raw);
                const token = parsed?.authenticated?.token || parsed?.authenticated?.access_token || parsed?.authenticated?.data?.token;
                if (token) {
                    headers.Authorization = 'Bearer ' + token;
                }
            }
        } catch (_) {
            // ignore storage errors
        }
        return headers;
    }

    function getOrderIdFromUrl() {
        const m = location.pathname.match(ROUTE_RE);
        return m ? m[1] || m[2] : null;
    }

    function removeBar() {
        const el = document.getElementById(BAR_ID);
        if (el) el.remove();
        lastOrderId = null;
        currentState = null;
    }

    function ensureStyles() {
        if (document.getElementById('fb-trip-pos-styles')) return;
        const style = document.createElement('style');
        style.id = 'fb-trip-pos-styles';
        style.textContent = `
      #${BAR_ID} {
        position: fixed;
        right: 20px;
        bottom: 20px;
        z-index: 9999;
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 10px 12px;
        background: #09090b;
        color: #f4f4f5;
        border: 1px solid #27272a;
        border-radius: 10px;
        box-shadow: 0 12px 30px rgba(0,0,0,0.38);
        font-family: Inter, system-ui, -apple-system, sans-serif;
        font-size: 12px;
      }
      #${BAR_ID} .fb-pos-count {
        color: #a1a1aa;
        padding: 0 6px 0 2px;
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
      }
      #${BAR_ID} button {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 36px;
        padding: 0 12px;
        border-radius: 7px;
        border: 1px solid #3f3f46;
        background: #18181b;
        color: #f4f4f5;
        font-size: 12px;
        font-weight: 500;
        cursor: pointer;
        transition: background 0.15s ease, border-color 0.15s ease;
        white-space: nowrap;
      }
      #${BAR_ID} button:hover:not(:disabled) { background: #27272a; }
      #${BAR_ID} button:disabled { opacity: 0.55; cursor: not-allowed; }
      #${BAR_ID} button.fb-keep-active {
        background: rgba(16,185,129,0.16);
        border-color: #10b981;
        color: #6ee7b7;
      }
      #${BAR_ID} button.fb-del-btn {
        border-color: rgba(239,68,68,0.45);
        color: #fca5a5;
      }
      #${BAR_ID} button.fb-del-btn:hover:not(:disabled) { background: rgba(239,68,68,0.18); }
      #${BAR_ID} .fb-pos-toast {
        color: #a1a1aa;
        font-size: 11px;
        margin-left: 4px;
        max-width: 180px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
      }
    `;
        document.head.appendChild(style);
    }

    function renderBar(orderId, state, msg) {
        ensureStyles();
        let bar = document.getElementById(BAR_ID);
        if (!bar) {
            bar = document.createElement('div');
            bar.id = BAR_ID;
            document.body.appendChild(bar);
        }

        const keep = !!state?.keep_positions;
        const count = typeof state?.positions_count === 'number' ? state.positions_count : '—';

        bar.innerHTML = '';

        const countSpan = document.createElement('span');
        countSpan.className = 'fb-pos-count';
        countSpan.textContent = `${count} pts`;
        bar.appendChild(countSpan);

        const keepBtn = document.createElement('button');
        keepBtn.type = 'button';
        keepBtn.className = keep ? 'fb-keep-active' : '';
        keepBtn.textContent = keep ? 'Keeping Location Data' : 'Keep Location Data';
        keepBtn.title = keep ? 'Protected from 15-day auto-delete and 2-min downsampling' : 'Click to protect this trip from 15-day auto-delete';
        keepBtn.addEventListener('click', async () => {
            keepBtn.disabled = true;
            try {
                const res = await fetch(`/int/v1/nvan/orders/${encodeURIComponent(orderId)}/toggle-keep-positions`, {
                    method: 'POST',
                    credentials: 'include',
                    headers: getAuthHeaders(),
                    body: JSON.stringify({ keep: !keep }),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data?.error || data?.errors?.[0] || 'Failed to update');
                currentState = Object.assign({}, currentState, { keep_positions: !!data.keep_positions });
                renderBar(orderId, currentState, data.keep_positions ? 'Protected' : 'Auto-delete in 15d');
            } catch (err) {
                renderBar(orderId, currentState, err.message || 'Error');
            }
        });
        bar.appendChild(keepBtn);

        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'fb-del-btn';
        delBtn.textContent = 'Delete Location Data';
        delBtn.addEventListener('click', async () => {
            const ok = window.confirm('Delete all stored GPS location points for this trip? This cannot be undone.');
            if (!ok) return;
            delBtn.disabled = true;
            try {
                const res = await fetch(`/int/v1/nvan/orders/${encodeURIComponent(orderId)}/positions`, {
                    method: 'DELETE',
                    credentials: 'include',
                    headers: getAuthHeaders(),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data?.error || data?.errors?.[0] || 'Failed to delete');
                currentState = Object.assign({}, currentState, { positions_count: 0 });
                renderBar(orderId, currentState, `Deleted ${data.deleted ?? 0}`);
            } catch (err) {
                renderBar(orderId, currentState, err.message || 'Error');
            }
        });
        bar.appendChild(delBtn);

        if (msg) {
            const toast = document.createElement('span');
            toast.className = 'fb-pos-toast';
            toast.textContent = msg;
            bar.appendChild(toast);
        }
    }

    async function sync() {
        const orderId = getOrderIdFromUrl();
        if (!orderId) {
            removeBar();
            return;
        }
        if (orderId === lastOrderId && document.getElementById(BAR_ID)) {
            return;
        }
        lastOrderId = orderId;
        try {
            const res = await fetch(`/int/v1/nvan/orders/${encodeURIComponent(orderId)}/position-retention`, {
                method: 'GET',
                credentials: 'include',
                headers: getAuthHeaders(),
            });
            if (!res.ok) return;
            currentState = await res.json();
            if (getOrderIdFromUrl() === orderId) {
                renderBar(orderId, currentState);
            }
        } catch (_) {
            // ignore network errors
        }
    }

    function ensureSubheaderStyles() {
        if (document.getElementById('fb-subheader-wrap-styles')) return;
        const style = document.createElement('style');
        style.id = 'fb-subheader-wrap-styles';
        style.textContent = `
      @media (max-width: 1200px) {
        .next-view-section-subheader {
          display: flex !important;
          flex-wrap: wrap !important;
          align-items: center !important;
          justify-content: space-between !important;
          gap: 8px !important;
          height: auto !important;
          min-height: 57px !important;
          max-height: none !important;
          flex: 0 0 auto !important;
          padding: 8px 16px 8px 20px !important;
          overflow: visible !important;
        }
        .next-view-section-subheader .next-view-section-subheader-left {
          flex: 0 1 auto !important;
        }
        .next-view-section-subheader .next-view-section-subheader-actions {
          flex: 1 1 auto !important;
          flex-wrap: wrap !important;
          justify-content: flex-end !important;
          min-width: 0 !important;
          gap: 6px !important;
          overflow: visible !important;
        }
        .next-view-section-subheader .next-view-section-subheader-actions > :not([hidden]) ~ :not([hidden]) {
          margin-left: 0 !important;
        }
        .next-view-section-subheader .next-view-section-subheader-actions input.w-64 {
          width: auto !important;
          flex: 1 1 150px !important;
          max-width: 256px !important;
          min-width: 120px !important;
        }
      }
    `;
        document.head.appendChild(style);
    }

    const origPush = history.pushState;
    history.pushState = function () {
        const r = origPush.apply(this, arguments);
        setTimeout(sync, 250);
        return r;
    };
    const origReplace = history.replaceState;
    history.replaceState = function () {
        const r = origReplace.apply(this, arguments);
        setTimeout(sync, 250);
        return r;
    };
    window.addEventListener('popstate', () => setTimeout(sync, 250));
    ensureSubheaderStyles();
    setInterval(sync, 1200);
    sync();
})();
