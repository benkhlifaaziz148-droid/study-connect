import { useEffect, useLayoutEffect, useRef, useState } from "react";
import { Link, useParams } from "react-router-dom";
import Avatar from "../components/profile/Avatar.jsx";
import { ArrowLeftIcon, UsersIcon } from "../components/Icons.jsx";
import { getGroup } from "../api/groups.js";
import { useCurrentUser } from "../context/currentUser.js";
import { useGroupChat } from "../hooks/useGroupChat.js";
import { groupColor, groupFiliereLabel } from "../utils/labels.js";
import "./GroupChatPage.css";

const MAX_LENGTH = 2000; // same as backend Message::MAX_LENGTH
const GROUP_WINDOW_MS = 5 * 60 * 1000; // consecutive messages of the same author within 5 min are grouped

const time = (iso) => new Date(iso).toLocaleTimeString("fr-FR", { hour: "2-digit", minute: "2-digit" });

function dayLabel(iso) {
  const d = new Date(iso);
  const today = new Date();
  const yesterday = new Date();
  yesterday.setDate(today.getDate() - 1);
  if (d.toDateString() === today.toDateString()) return "Aujourd’hui";
  if (d.toDateString() === yesterday.toDateString()) return "Hier";
  return d.toLocaleDateString("fr-FR", { weekday: "long", day: "numeric", month: "long" });
}

function typingText(names) {
  if (names.length === 1) return `${names[0]} est en train d’écrire…`;
  if (names.length === 2) return `${names[0]} et ${names[1]} écrivent…`;
  return "Plusieurs membres écrivent…";
}

/** /groupes/:id/discussion — real-time group chat (Module 4). */
export default function GroupChatPage() {
  const { id } = useParams();
  const { user } = useCurrentUser();
  const chat = useGroupChat(Number(id), user);
  const [group, setGroup] = useState(null);
  const [text, setText] = useState("");

  const listRef = useRef(null);
  const inputRef = useRef(null);
  const stickToBottom = useRef(true); // follow new messages unless the user scrolled up to read
  const olderAnchor = useRef(null); // keeps the scroll position when older messages are added on top

  useEffect(() => {
    getGroup(id).then(setGroup).catch(() => {});
  }, [id]);

  useEffect(() => {
    document.title = `StudyConnect – Discussion${group ? ` · ${group.nom}` : ""}`;
  }, [group]);

  // Scroll management after each render of the list.
  useLayoutEffect(() => {
    const el = listRef.current;
    if (!el) return;
    if (olderAnchor.current !== null) {
      el.scrollTop = el.scrollHeight - olderAnchor.current;
      olderAnchor.current = null;
    } else if (stickToBottom.current) {
      el.scrollTop = el.scrollHeight;
    }
  }, [chat.messages, chat.typingNames.length]);

  const onScroll = () => {
    const el = listRef.current;
    stickToBottom.current = el.scrollHeight - el.scrollTop - el.clientHeight < 80;
    if (el.scrollTop < 60 && chat.hasMore && !chat.loadingOlder) {
      olderAnchor.current = el.scrollHeight - el.scrollTop;
      chat.loadOlder();
    }
  };

  const submit = (e) => {
    e?.preventDefault();
    const content = text.trim();
    if (!content || content.length > MAX_LENGTH) return;
    stickToBottom.current = true;
    chat.send(content);
    setText("");
    inputRef.current?.focus();
  };

  const onKeyDown = (e) => {
    // Enter sends, Shift+Enter adds a line break.
    if (e.key === "Enter" && !e.shiftKey && !e.nativeEvent.isComposing) {
      e.preventDefault();
      submit();
    }
  };

  // Auto-grow the text box (up to ~6 lines).
  useLayoutEffect(() => {
    const el = inputRef.current;
    if (!el) return;
    el.style.height = "auto";
    el.style.height = `${Math.min(el.scrollHeight, 140)}px`;
  }, [text]);

  if (chat.error && chat.messages.length === 0) {
    return (
      <div className="alert alert-warning">
        {chat.error} <Link to={`/groupes/${id}`}>Retour au groupe</Link>
      </div>
    );
  }

  const remaining = MAX_LENGTH - text.length;

  return (
    <div className="chat">
      <header className="chat__head">
        <Link to={`/groupes/${id}`} className="chat__back" aria-label="Retour au groupe">
          <ArrowLeftIcon width={16} height={16} />
        </Link>
        <span className="chat__icon" style={{ background: `${groupColor(id)}22`, color: groupColor(id) }} aria-hidden="true">
          <UsersIcon width={18} height={18} />
        </span>
        <div className="chat__title">
          <h1>{group?.nom ?? "Discussion"}</h1>
          {group && (
            <span>
              {groupFiliereLabel(group.filiere)} · {group.membres} membre{group.membres > 1 ? "s" : ""}
            </span>
          )}
        </div>
        <span className={`chat__status is-${chat.status}`} role="status">
          <i aria-hidden="true" />
          {chat.status === "live" ? "En direct" : chat.status === "connecting" ? "Connexion…" : "Reconnexion…"}
        </span>
      </header>

      <div className="chat__list" ref={listRef} onScroll={onScroll} aria-live="polite" aria-label="Messages">
        {chat.loading && (
          <p className="chat__info" role="status">
            <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
            Chargement des messages…
          </p>
        )}
        {chat.loadingOlder && <p className="chat__info">Chargement des messages précédents…</p>}
        {!chat.loading && !chat.hasMore && chat.messages.length > 0 && (
          <p className="chat__info">Début de la discussion</p>
        )}
        {!chat.loading && chat.messages.length === 0 && (
          <div className="chat__empty">
            <strong>Aucun message pour le moment</strong>
            <span>Lancez la discussion : présentez-vous ou proposez une première réunion.</span>
          </div>
        )}

        {chat.messages.map((m, i) => {
          const prev = chat.messages[i - 1];
          const mine = m.auteur?.id === user.id;
          const newDay = !prev || new Date(prev.createdAt).toDateString() !== new Date(m.createdAt).toDateString();
          const grouped =
            !newDay &&
            prev?.auteur?.id === m.auteur?.id &&
            new Date(m.createdAt) - new Date(prev.createdAt) < GROUP_WINDOW_MS;

          return (
            <div key={m.id ?? m.clientId}>
              {newDay && (
                <div className="chat__day">
                  <span>{dayLabel(m.createdAt)}</span>
                </div>
              )}
              <div className={`chat__msg ${mine ? "is-mine" : ""} ${grouped ? "is-grouped" : ""}`}>
                {!mine && (
                  <div className="chat__avatar">
                    {!grouped &&
                      (m.auteur ? (
                        <Link to={`/etudiants/${m.auteur.id}`} aria-label={`Profil de ${m.auteur.prenom}`}>
                          <Avatar etudiant={m.auteur} size={34} />
                        </Link>
                      ) : (
                        <Avatar etudiant={{ prenom: "?", nom: "" }} size={34} />
                      ))}
                  </div>
                )}
                <div className="chat__body">
                  {!grouped && (
                    <div className="chat__meta">
                      {!mine && <strong>{m.auteur ? `${m.auteur.prenom} ${m.auteur.nom}` : "Ancien membre"}</strong>}
                      <time dateTime={m.createdAt}>{time(m.createdAt)}</time>
                    </div>
                  )}
                  {/* Plain text only (never HTML): a message cannot inject a script. */}
                  <p className={`chat__bubble ${m.pending ? "is-pending" : ""} ${m.failed ? "is-failed" : ""}`}>{m.contenu}</p>
                  {m.pending && <small className="chat__state">Envoi…</small>}
                  {m.failed && (
                    <small className="chat__state is-error">
                      Non envoyé : {m.failed}{" "}
                      <button type="button" onClick={() => chat.retry(m)}>
                        Réessayer
                      </button>
                    </small>
                  )}
                </div>
              </div>
            </div>
          );
        })}
      </div>

      <div className="chat__typing" aria-live="polite">
        {chat.typingNames.length > 0 && (
          <>
            <span className="chat__dots" aria-hidden="true">
              <i />
              <i />
              <i />
            </span>
            {typingText(chat.typingNames)}
          </>
        )}
      </div>

      <form className="chat__composer" onSubmit={submit}>
        <textarea
          ref={inputRef}
          rows={1}
          value={text}
          placeholder="Écrire un message…"
          aria-describedby="chat-hint"
          onChange={(e) => {
            setText(e.target.value);
            if (e.target.value.trim()) chat.notifyTyping();
          }}
          onKeyDown={onKeyDown}
          aria-label="Votre message"
          disabled={chat.loading}
        />
        {remaining < 200 && <span className={`chat__counter ${remaining < 0 ? "is-over" : ""}`}>{remaining}</span>}
        <button type="submit" className="btn chat__send" disabled={!text.trim() || remaining < 0}>
          Envoyer
        </button>
      </form>
      <p id="chat-hint" className="chat__hint">
        Entrée pour envoyer · Maj+Entrée pour aller à la ligne
      </p>
    </div>
  );
}
