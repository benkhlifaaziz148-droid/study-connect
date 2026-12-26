import { useCallback, useEffect, useRef, useState } from "react";
import { listMessages, mercureAuth, sendMessage, sendTyping } from "../api/chat.js";
import { parseApiError } from "../api/client.js";
import { pollWhenNotLive } from "../utils/realtime.js";

const TYPING_VISIBLE_MS = 3500; // how long "X écrit…" stays after the last signal
const TYPING_SEND_EVERY_MS = 2000; // the server accepts 1 signal / 2 s anyway
const RECONNECT_DELAY_MS = 3000;
const POLL_MS = 3000; // only while real time does not work

/**
 * Merge server messages into the list: deduplicated by id and sorted.
 * My optimistic copies (no id yet) stay at the end until the server confirms them.
 * (A message can arrive twice — from the hub and from the POST response — the id dedupes it.)
 */
function merge(list, incoming) {
  const byId = new Map(list.filter((m) => m.id).map((m) => [m.id, m]));
  for (const m of incoming) byId.set(m.id, m);
  const pending = list.filter((m) => !m.id);
  return [...[...byId.values()].sort((a, b) => a.id - b.id), ...pending];
}

const without = (obj, key) => {
  const copy = { ...obj };
  delete copy[key];
  return copy;
};

/**
 * Real-time chat of a group (Module 4).
 *  - history from the API (older pages on demand)
 *  - live updates from the Mercure hub (EventSource = Server-Sent Events), auto-reconnect
 *  - after a disconnection: catches up the messages sent meanwhile (?apres=lastId)
 *  - optimistic sending (message shown at once, confirmed by the server)
 *  - "X est en train d'écrire…"
 */
export function useGroupChat(groupId, me) {
  const [messages, setMessages] = useState([]);
  const [hasMore, setHasMore] = useState(false);
  const [loading, setLoading] = useState(true);
  const [loadingOlder, setLoadingOlder] = useState(false);
  const [error, setError] = useState("");
  const [status, setStatus] = useState("connecting"); // connecting | live | reconnecting
  const [typing, setTyping] = useState({}); // { [etudiantId]: { prenom, until } }

  const lastIdRef = useRef(0);
  const lastTypingSentRef = useRef(0);
  const meIdRef = useRef(me.id);

  const remember = (items) => {
    for (const m of items) if (m.id > lastIdRef.current) lastIdRef.current = m.id;
  };

  // ---- history + live connection ----
  useEffect(() => {
    let cancelled = false;
    let source = null;
    let retryTimer = null;
    let stopPolling = null;
    const isLive = () => source?.readyState === EventSource.OPEN;
    let wasDisconnected = false;

    // (The page is keyed by group id, so the state starts fresh for each group.)
    lastIdRef.current = 0;

    const onEvent = (event) => {
      let data;
      try {
        data = JSON.parse(event.data);
      } catch {
        return;
      }
      if (data.type === "message") {
        remember([data.message]);
        setMessages((list) => merge(list, [data.message]));
        // The author stopped typing since they just sent a message.
        setTyping((t) => without(t, data.message.auteur?.id));
      } else if (data.type === "message-supprime") {
        setMessages((list) => list.filter((m) => m.id !== data.id));
      } else if (data.type === "typing" && data.etudiant.id !== meIdRef.current) {
        setTyping((t) => ({ ...t, [data.etudiant.id]: { prenom: data.etudiant.prenom, until: Date.now() + TYPING_VISIBLE_MS } }));
      }
    };

    const catchUp = async () => {
      try {
        const { items } = await listMessages(groupId, { apres: lastIdRef.current, limit: 100 });
        if (cancelled || items.length === 0) return;
        remember(items);
        setMessages((list) => merge(list, items));
      } catch {
        /* next reconnection will try again */
      }
    };

    const connect = async (topic) => {
      try {
        await mercureAuth(); // refreshes the cookie (topics of my groups, short-lived)
      } catch {
        /* keep trying below */
      }
      if (cancelled) return;
      source = new EventSource(`/.well-known/mercure?topic=${encodeURIComponent(topic)}`);
      source.onopen = () => {
        setStatus("live");
        if (wasDisconnected) catchUp();
        wasDisconnected = false;
      };
      source.onmessage = onEvent;
      source.onerror = () => {
        wasDisconnected = true;
        setStatus("reconnecting");
        // The browser retries by itself, except after an HTTP error (e.g. expired cookie → 401):
        // then we refresh the cookie and reconnect ourselves.
        if (source.readyState === EventSource.CLOSED) {
          source.close();
          retryTimer = setTimeout(() => connect(topic), RECONNECT_DELAY_MS);
        }
      };
    };

    listMessages(groupId)
      .then(({ items, hasMore: more, topic }) => {
        if (cancelled) return;
        remember(items);
        setMessages(items);
        setHasMore(more);
        setLoading(false);
        connect(topic);
        stopPolling = pollWhenNotLive(catchUp, isLive, POLL_MS);
      })
      .catch((err) => {
        if (cancelled) return;
        const { status: code, message } = parseApiError(err);
        setError(code === 403 ? "La discussion est réservée aux membres du groupe." : message);
        setLoading(false);
      });

    return () => {
      cancelled = true;
      clearTimeout(retryTimer);
      stopPolling?.();
      source?.close();
    };
  }, [groupId]);

  // ---- hide "X écrit…" after a few seconds of silence ----
  const typingCount = Object.keys(typing).length;
  useEffect(() => {
    if (typingCount === 0) return undefined;
    const timer = setInterval(() => {
      const now = Date.now();
      setTyping((t) => Object.fromEntries(Object.entries(t).filter(([, v]) => v.until > now)));
    }, 1000);
    return () => clearInterval(timer);
  }, [typingCount]);

  // ---- actions ----
  const loadOlder = useCallback(async () => {
    const oldest = messages.find((m) => m.id);
    if (!oldest || loadingOlder || !hasMore) return;
    setLoadingOlder(true);
    try {
      const { items, hasMore: more } = await listMessages(groupId, { avant: oldest.id });
      setMessages((list) => merge(list, items));
      setHasMore(more);
    } catch (err) {
      setError(parseApiError(err).message);
    } finally {
      setLoadingOlder(false);
    }
  }, [groupId, messages, loadingOlder, hasMore]);

  const send = useCallback(
    async (text, retryOf = null) => {
      const clientId = retryOf ?? `tmp-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
      const draft = {
        clientId,
        contenu: text,
        createdAt: new Date().toISOString(),
        auteur: { id: me.id, prenom: me.prenom, nom: me.nom, photo: me.photo },
        pending: true,
      };
      setMessages((list) => [...list.filter((m) => m.clientId !== clientId), draft]);
      lastTypingSentRef.current = 0;
      try {
        const saved = await sendMessage(groupId, text);
        remember([saved]);
        setMessages((list) => merge(list.filter((m) => m.clientId !== clientId), [saved]));
      } catch (err) {
        const { message } = parseApiError(err);
        setMessages((list) => list.map((m) => (m.clientId === clientId ? { ...m, pending: false, failed: message } : m)));
      }
    },
    [groupId, me],
  );

  const retry = useCallback((m) => send(m.contenu, m.clientId), [send]);

  const notifyTyping = useCallback(() => {
    const now = Date.now();
    if (now - lastTypingSentRef.current < TYPING_SEND_EVERY_MS) return;
    lastTypingSentRef.current = now;
    sendTyping(groupId).catch(() => {});
  }, [groupId]);

  const typingNames = Object.values(typing).map((t) => t.prenom);

  return { messages, hasMore, loading, loadingOlder, error, status, typingNames, loadOlder, send, retry, notifyTyping };
}
