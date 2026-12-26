import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useLocation, useNavigate } from "react-router-dom";
import { mercureAuth } from "../../api/chat.js";
import { deleteNotification, listNotifications, markAllNotificationsRead, markNotificationRead } from "../../api/notifications.js";
import { NotificationsContext } from "../../context/notifications.js";
import NotificationToasts from "../notifications/NotificationToasts.jsx";
import { pollWhenNotLive } from "../../utils/realtime.js";

const RECONNECT_DELAY_MS = 5000;
const POLL_MS = 10000; // only while real time does not work
const LATEST = 10;

/**
 * Notifications for every page after login:
 *  - loads the latest ones + the unread count, then listens to the student's private Mercure topic
 *    (new notification → bell + toast; "lues" from another tab → reload);
 *  - a notification about the page already open (e.g. the chat you are reading) is marked read at once;
 *  - shows "(3)" in the browser tab title.
 */
export default function NotificationsProvider({ children }) {
  const navigate = useNavigate();
  const location = useLocation();
  const [items, setItems] = useState([]);
  const [nonLues, setNonLues] = useState(0);
  const [live, setLive] = useState(false);
  const [toasts, setToasts] = useState([]);
  const pathRef = useRef(location.pathname);
  pathRef.current = location.pathname;

  const refresh = useCallback(async () => {
    try {
      const data = await listNotifications({ limit: LATEST });
      setItems(data.items);
      setNonLues(data.nonLues);
    } catch {
      /* the bell is not critical */
    }
  }, []);

  // Real time.
  useEffect(() => {
    let source = null;
    let retryTimer = null;
    let cancelled = false;
    let wasDisconnected = false;

    const onEvent = async (event) => {
      let data;
      try {
        data = JSON.parse(event.data);
      } catch {
        return;
      }
      if (data.type === "lues") {
        refresh();
        return;
      }
      if (data.type !== "notification") return;

      const n = data.notification;
      // Already looking at it (e.g. this chat is open): read at once, no toast.
      if (n.lien === pathRef.current) {
        try {
          const read = await markNotificationRead(n.id);
          setItems((list) => [read, ...list.filter((i) => i.id !== n.id)].slice(0, LATEST));
          setNonLues(read.nonLues);
        } catch {
          /* ignore */
        }
        return;
      }
      setItems((list) => [n, ...list.filter((i) => i.id !== n.id)].slice(0, LATEST));
      setNonLues(data.nonLues);
      setToasts((list) => [...list.filter((t) => t.id !== n.id), n].slice(-3));
    };

    const connect = async () => {
      let topic = null;
      try {
        const auth = await mercureAuth();
        topic = auth.topics.find((t) => t.includes("/etudiants/"));
      } catch {
        /* retry below */
      }
      if (cancelled) return;
      if (!topic) {
        retryTimer = setTimeout(connect, RECONNECT_DELAY_MS);
        return;
      }
      source = new EventSource(`/.well-known/mercure?topic=${encodeURIComponent(topic)}`);
      source.onopen = () => {
        setLive(true);
        if (wasDisconnected) refresh(); // missed while disconnected
        wasDisconnected = false;
      };
      source.onmessage = onEvent;
      source.onerror = () => {
        setLive(false);
        wasDisconnected = true;
        if (source.readyState === EventSource.CLOSED) {
          source.close();
          retryTimer = setTimeout(connect, RECONNECT_DELAY_MS);
        }
      };
    };

    refresh();
    connect();
    const stopPolling = pollWhenNotLive(refresh, () => source?.readyState === EventSource.OPEN, POLL_MS);
    return () => {
      cancelled = true;
      stopPolling();
      clearTimeout(retryTimer);
      source?.close();
    };
  }, [refresh]);

  // "(3) StudyConnect – …" in the tab title.
  useEffect(() => {
    const apply = () => {
      const base = document.title.replace(/^\(\d+\+?\)\s*/, "");
      const next = nonLues > 0 ? `(${nonLues > 99 ? "99+" : nonLues}) ${base}` : base;
      if (document.title !== next) document.title = next;
    };
    apply();
    // Pages set their own title after rendering: re-apply when it changes.
    const titleEl = document.querySelector("title");
    if (!titleEl) return undefined;
    const observer = new MutationObserver(apply);
    observer.observe(titleEl, { childList: true });
    return () => observer.disconnect();
  }, [nonLues]);

  /** Click on a notification: mark read, then go to its page. */
  const open = useCallback(
    async (n) => {
      setToasts((list) => list.filter((t) => t.id !== n.id));
      if (!n.lue) {
        setItems((list) => list.map((i) => (i.id === n.id ? { ...i, lue: true } : i)));
        setNonLues((c) => Math.max(0, c - 1));
        markNotificationRead(n.id)
          .then((r) => setNonLues(r.nonLues))
          .catch(() => {});
      }
      navigate(n.lien);
    },
    [navigate],
  );

  const markAllRead = useCallback(async () => {
    setItems((list) => list.map((i) => ({ ...i, lue: true })));
    setNonLues(0);
    try {
      await markAllNotificationsRead();
    } catch {
      refresh();
    }
  }, [refresh]);

  const remove = useCallback(
    async (id) => {
      setItems((list) => list.filter((i) => i.id !== id));
      try {
        await deleteNotification(id);
      } finally {
        refresh();
      }
    },
    [refresh],
  );

  const value = useMemo(() => ({ items, nonLues, live, open, markAllRead, remove, refresh }), [items, nonLues, live, open, markAllRead, remove, refresh]);

  return (
    <NotificationsContext.Provider value={value}>
      {children}
      <NotificationToasts toasts={toasts} onOpen={open} onClose={(id) => setToasts((list) => list.filter((t) => t.id !== id))} />
    </NotificationsContext.Provider>
  );
}
