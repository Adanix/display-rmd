const SUPPORTED_SCHEMA_VERSION = 1;

export class SnapshotClient {
    constructor(config) {
        this.snapshotUrl = config.snapshotUrl;
        this.heartbeatUrl = config.heartbeatUrl;
        this.ackUrl = config.ackUrl;
        this.pairUrl = config.pairUrl;
        this.appVersion = config.appVersion || '1.0.0';
        this.isPublicMode = Boolean(config.isPublicMode);
        this.backoffMs = 2000;
        this.lastEtag = null;
    }

    validateSnapshot(data) {
        if (!data || typeof data !== 'object') {
            return false;
        }
        if (Number(data.schema_version) !== SUPPORTED_SCHEMA_VERSION) {
            return false;
        }
        if (!data.mosque || !data.prayer_schedule || !Array.isArray(data.playlist)) {
            return false;
        }
        return true;
    }

    async fetchSnapshot() {
        const headers = { Accept: 'application/json' };
        if (this.lastEtag) {
            headers['If-None-Match'] = this.lastEtag;
        }

        const res = await fetch(this.snapshotUrl, {
            credentials: this.isPublicMode ? 'omit' : 'same-origin',
            headers,
            cache: 'no-store',
        });

        if (res.status === 401) {
            if (!this.isPublicMode && this.pairUrl) {
                window.location.href = this.pairUrl;
            }
            return null;
        }

        if (res.status === 304) {
            this.backoffMs = 2000;
            return { notModified: true };
        }

        if (!res.ok) {
            throw new Error(`HTTP ${res.status}`);
        }

        const etag = res.headers.get('ETag');
        if (etag) {
            this.lastEtag = etag;
        }

        const data = await res.json();
        if (!this.validateSnapshot(data)) {
            throw new Error('Incompatible or invalid snapshot schema');
        }

        this.backoffMs = 2000;
        return data;
    }

    async sendHeartbeat(telemetry) {
        if (this.isPublicMode || !this.heartbeatUrl) {
            return null;
        }
        try {
            const res = await fetch(this.heartbeatUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({
                    app_version: this.appVersion,
                    resolution: `${window.screen.width}x${window.screen.height}`,
                    browser_class: navigator.userAgent.slice(0, 110),
                    ...telemetry,
                }),
            });

            if (res.status === 401) {
                window.location.href = this.pairUrl;
                return null;
            }
            return res.ok ? await res.json() : null;
        } catch {
            return null;
        }
    }

    async sendAck(eventType, snapshotVersion = null, stateEventKey = null, detail = null) {
        if (this.isPublicMode || !this.ackUrl) {
            return;
        }
        try {
            await fetch(this.ackUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({
                    event_type: eventType,
                    snapshot_version: snapshotVersion,
                    state_event_key: stateEventKey,
                    detail,
                }),
            });
        } catch {
            // Queue silently when offline
        }
    }

    nextBackoffMs() {
        const jitter = Math.floor(Math.random() * 1000);
        const wait = Math.min(60000, this.backoffMs + jitter);
        this.backoffMs = Math.min(60000, this.backoffMs * 2);
        return wait;
    }
}
