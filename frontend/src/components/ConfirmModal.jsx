import { useEffect } from "react";
import "./ConfirmModal.css";

/** Bootstrap 5 confirmation dialog (controlled by React). */
export default function ConfirmModal({ title, children, confirmLabel = "Confirmer", danger = false, busy = false, onConfirm, onCancel }) {
  useEffect(() => {
    const onKey = (e) => e.key === "Escape" && !busy && onCancel();
    document.addEventListener("keydown", onKey);
    document.body.classList.add("modal-open");
    return () => {
      document.removeEventListener("keydown", onKey);
      document.body.classList.remove("modal-open");
    };
  }, [busy, onCancel]);

  return (
    <>
      <div className="modal d-block confirm-modal" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
        <div className="modal-dialog modal-dialog-centered">
          <div className="modal-content">
            <div className="modal-header">
              <h5 className="modal-title" id="confirm-title">
                {title}
              </h5>
              <button type="button" className="btn-close" aria-label="Fermer" onClick={onCancel} disabled={busy} />
            </div>
            <div className="modal-body">{children}</div>
            <div className="modal-footer">
              <button type="button" className="btn btn-light" onClick={onCancel} disabled={busy}>
                Annuler
              </button>
              <button
                type="button"
                className={`btn ${danger ? "btn-danger" : "confirm-modal__ok"}`}
                onClick={onConfirm}
                disabled={busy}
                autoFocus
              >
                {busy && <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />}
                {confirmLabel}
              </button>
            </div>
          </div>
        </div>
      </div>
      <div className="modal-backdrop show" />
    </>
  );
}
