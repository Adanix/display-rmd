const DB_NAME = 'mdis_tv_offline_store';
const DB_VERSION = 1;
const SNAPSHOT_STORE = 'snapshots';
const AUDIO_STORE = 'played_audio';
const MEDIA_CACHE_NAME = 'mdis-tv-media-v1';

function openDb() {
    return new Promise((resolve, reject) => {
        if (typeof indexedDB === 'undefined') {
            reject(new Error('IndexedDB unavailable'));
            return;
        }
        const req = indexedDB.open(DB_NAME, DB_VERSION);
        req.onupgradeneeded = () => {
            const db = req.result;
            if (!db.objectStoreNames.contains(SNAPSHOT_STORE)) {
                db.createObjectStore(SNAPSHOT_STORE, { keyPath: 'slot' });
            }
            if (!db.objectStoreNames.contains(AUDIO_STORE)) {
                db.createObjectStore(AUDIO_STORE, { keyPath: 'eventKey' });
            }
        };
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    });
}

export async function saveSnapshot(snapshot) {
    try {
        const db = await openDb();
        const prev = await loadLatestSnapshot();
        const tx = db.transaction(SNAPSHOT_STORE, 'readwrite');
        const store = tx.objectStore(SNAPSHOT_STORE);
        if (prev && prev.snapshot_version !== snapshot.snapshot_version) {
            store.put({ slot: 'previous', savedAt: Date.now(), payload: prev });
        }
        store.put({ slot: 'current', savedAt: Date.now(), payload: snapshot });
        return await new Promise((resolve) => {
            tx.oncomplete = () => resolve(true);
            tx.onerror = () => resolve(false);
        });
    } catch {
        return false;
    }
}

export async function loadLatestSnapshot() {
    try {
        const db = await openDb();
        const tx = db.transaction(SNAPSHOT_STORE, 'readonly');
        const store = tx.objectStore(SNAPSHOT_STORE);
        const current = await new Promise((resolve) => {
            const req = store.get('current');
            req.onsuccess = () => resolve(req.result?.payload ?? null);
            req.onerror = () => resolve(null);
        });
        if (current) {
            return current;
        }
        return await new Promise((resolve) => {
            const req = store.get('previous');
            req.onsuccess = () => resolve(req.result?.payload ?? null);
            req.onerror = () => resolve(null);
        });
    } catch {
        return null;
    }
}

export async function hasPlayedAudioKey(eventKey) {
    if (!eventKey) {
        return true;
    }
    try {
        const db = await openDb();
        const tx = db.transaction(AUDIO_STORE, 'readonly');
        const req = tx.objectStore(AUDIO_STORE).get(eventKey);
        return await new Promise((resolve) => {
            req.onsuccess = () => resolve(Boolean(req.result));
            req.onerror = () => resolve(false);
        });
    } catch {
        return false;
    }
}

export async function markAudioKeyPlayed(eventKey) {
    if (!eventKey) {
        return;
    }
    try {
        const db = await openDb();
        const tx = db.transaction(AUDIO_STORE, 'readwrite');
        tx.objectStore(AUDIO_STORE).put({ eventKey, playedAt: Date.now() });
    } catch {
        // Ignore storage quota failure gracefully
    }
}

export async function precacheMediaUrls(urls) {
    if (typeof caches === 'undefined' || !Array.isArray(urls) || urls.length === 0) {
        return;
    }
    try {
        const cache = await caches.open(MEDIA_CACHE_NAME);
        for (const url of urls) {
            if (!url) continue;
            try {
                const existing = await cache.match(url);
                if (!existing) {
                    const res = await fetch(url, { credentials: 'same-origin' });
                    if (res.ok) {
                        await cache.put(url, res);
                    }
                }
            } catch {
                // Keep existing cached assets if one media item fails
            }
        }
    } catch {
        // Ignore Cache Storage restriction
    }
}
