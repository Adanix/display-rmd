const DB_NAME = 'mdis_tv_offline_store';
const DB_VERSION = 1;
const SNAPSHOT_STORE = 'snapshots';
const AUDIO_STORE = 'played_audio';
const MEDIA_CACHE_NAME = 'mdis-tv-media-v1';
const MAX_CACHED_MEDIA_ITEMS = 40;

let sharedDbPromise = null;

function openDb() {
    if (sharedDbPromise) {
        return sharedDbPromise;
    }
    sharedDbPromise = new Promise((resolve, reject) => {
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
        req.onsuccess = () => {
            const db = req.result;
            db.onclose = () => {
                sharedDbPromise = null;
            };
            resolve(db);
        };
        req.onerror = () => {
            sharedDbPromise = null;
            reject(req.error);
        };
    });
    return sharedDbPromise;
}

function canonicalMediaKey(rawUrl) {
    try {
        const parsed = new URL(rawUrl, window.location.origin);
        return `${parsed.origin}${parsed.pathname}`;
    } catch {
        return String(rawUrl || '').split('?')[0];
    }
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
    if (typeof caches === 'undefined' || !Array.isArray(urls)) {
        return;
    }
    const cleanUrls = urls.filter((u) => typeof u === 'string' && u.length > 0).slice(0, MAX_CACHED_MEDIA_ITEMS);
    try {
        const cache = await caches.open(MEDIA_CACHE_NAME);
        const activeCanonicalSet = new Set(cleanUrls.map(canonicalMediaKey));

        // Evict stale or rotated-signature entries so Smart TV storage never grows unbounded
        const existingKeys = await cache.keys();
        const cachedCanonical = new Map();
        for (const req of existingKeys) {
            const cKey = canonicalMediaKey(req.url);
            if (!activeCanonicalSet.has(cKey)) {
                await cache.delete(req);
            } else {
                cachedCanonical.set(cKey, req);
            }
        }

        for (const url of cleanUrls) {
            const cKey = canonicalMediaKey(url);
            if (cachedCanonical.has(cKey)) {
                continue;
            }
            try {
                const res = await fetch(url, { credentials: 'omit' });
                if (res.ok) {
                    await cache.put(cKey, res);
                    cachedCanonical.set(cKey, true);
                }
            } catch {
                // Keep existing cached assets if one media item fails
            }
        }
    } catch {
        // Ignore Cache Storage restriction
    }
}
