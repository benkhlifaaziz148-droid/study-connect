import { useEffect, useState } from "react";
import ConfirmModal from "../ConfirmModal.jsx";
import { connectGoogle, disconnectGoogle, getGoogleStatus } from "../../api/evenements.js";
import { parseApiError } from "../../api/client.js";
import { CalendarIcon, CheckIcon } from "../Icons.jsx";
import "./GoogleCalendarCard.css";

/**
 * "Google Agenda" card: connect (OAuth, leaves the app for Google and comes back),
 * shows the connected address, disconnect. Hidden when the server has no Google client configured.
 */
export default function GoogleCalendarCard({ onChange }) {
  const [status, setStatus] = useState(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [confirming, setConfirming] = useState(false);

  useEffect(() => {
    getGoogleStatus()
      .then(setStatus)
      .catch(() => setStatus({ configure: false }));
  }, []);

  if (!status || !status.configure) return null;

  const connect = async () => {
    setBusy(true);
    setError("");
    try {
      await connectGoogle(); // the browser goes to accounts.google.com
    } catch (err) {
      setError(parseApiError(err).message);
      setBusy(false);
    }
  };

  const disconnect = async () => {
    setBusy(true);
    try {
      await disconnectGoogle();
      setStatus({ ...status, connecte: false, email: null });
      onChange?.();
    } catch (err) {
      setError(parseApiError(err).message);
    } finally {
      setBusy(false);
      setConfirming(false);
    }
  };

  return (
    <section className={`gcal ${status.connecte ? "is-connected" : ""}`} aria-label="Google Agenda">
      <span className="gcal__icon" aria-hidden="true">
        {status.connecte ? <CheckIcon width={16} height={16} /> : <CalendarIcon width={18} height={18} />}
      </span>
      <div className="gcal__text">
        {status.connecte ? (
          <>
            <strong>Google Agenda connecté</strong>
            <small>
              {status.email ? `${status.email} · ` : ""}vos événements sont ajoutés au calendrier « StudyConnect ».
            </small>
          </>
        ) : (
          <>
            <strong>Synchronisez avec Google Agenda</strong>
            <small>Les événements auxquels vous participez apparaîtront dans un calendrier « StudyConnect », mis à jour automatiquement.</small>
          </>
        )}
        {error && <small className="gcal__error">{error}</small>}
      </div>
      {status.connecte ? (
        <button type="button" className="btn gcal__btn gcal__btn--ghost" onClick={() => setConfirming(true)} disabled={busy}>
          Déconnecter
        </button>
      ) : (
        <button type="button" className="btn gcal__btn" onClick={connect} disabled={busy}>
          {busy ? <span className="spinner-border spinner-border-sm" aria-hidden="true" /> : <GoogleLogo />}
          Connecter Google Agenda
        </button>
      )}

      {confirming && (
        <ConfirmModal title="Déconnecter Google Agenda ?" confirmLabel="Déconnecter" danger busy={busy} onConfirm={disconnect} onCancel={() => setConfirming(false)}>
          Le calendrier « StudyConnect » sera supprimé de votre compte Google et StudyConnect n’y aura plus accès. Vos inscriptions aux événements sont conservées.
        </ConfirmModal>
      )}
    </section>
  );
}

function GoogleLogo() {
  return (
    <svg width="14" height="14" viewBox="0 0 48 48" aria-hidden="true">
      <path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z" />
      <path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z" />
      <path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-7.9l-6.5 5C9.5 39.6 16.2 44 24 44z" />
      <path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z" />
    </svg>
  );
}
