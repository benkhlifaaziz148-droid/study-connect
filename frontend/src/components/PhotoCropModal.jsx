import { useCallback, useEffect, useState } from "react";
import Cropper from "react-easy-crop";
import { cropToSquare, PHOTO_SIZE } from "../utils/cropImage.js";
import "./PhotoCropModal.css";

/**
 * Bootstrap 5 modal (controlled by React, no Bootstrap JS needed) where the student
 * drags / zooms the photo inside a fixed square frame, then accepts it.
 */
export default function PhotoCropModal({ imageSrc, onCancel, onConfirm }) {
  const [crop, setCrop] = useState({ x: 0, y: 0 });
  const [zoom, setZoom] = useState(1);
  const [area, setArea] = useState(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const onCropComplete = useCallback((_, pixels) => setArea(pixels), []);

  // Escape closes the dialog; lock page scroll while it is open.
  useEffect(() => {
    const onKey = (e) => e.key === "Escape" && !busy && onCancel();
    document.addEventListener("keydown", onKey);
    document.body.classList.add("modal-open");
    return () => {
      document.removeEventListener("keydown", onKey);
      document.body.classList.remove("modal-open");
    };
  }, [busy, onCancel]);

  const accept = async () => {
    if (!area) return;
    setBusy(true);
    setError("");
    try {
      onConfirm(await cropToSquare(imageSrc, area));
    } catch (e) {
      setError(e.message);
      setBusy(false);
    }
  };

  return (
    <>
      <div className="modal d-block crop-modal" role="dialog" aria-modal="true" aria-labelledby="crop-title">
        <div className="modal-dialog modal-dialog-centered">
          <div className="modal-content">
            <div className="modal-header">
              <h5 className="modal-title" id="crop-title">
                Recadrer votre photo
              </h5>
              <button type="button" className="btn-close" aria-label="Fermer" onClick={onCancel} disabled={busy} />
            </div>

            <div className="modal-body">
              <div className="crop-modal__stage">
                <Cropper
                  image={imageSrc}
                  crop={crop}
                  zoom={zoom}
                  aspect={1}
                  cropShape="round"
                  showGrid={false}
                  onCropChange={setCrop}
                  onZoomChange={setZoom}
                  onCropComplete={onCropComplete}
                />
              </div>

              <label htmlFor="crop-zoom" className="form-label crop-modal__zoom-label">
                Zoom
              </label>
              <input
                id="crop-zoom"
                type="range"
                className="form-range"
                min={1}
                max={3}
                step={0.01}
                value={zoom}
                onChange={(e) => setZoom(Number(e.target.value))}
              />
              <p className="crop-modal__help">
                Faites glisser l’image pour la centrer. Elle sera enregistrée en {PHOTO_SIZE} × {PHOTO_SIZE} px.
              </p>
              {error && <div className="alert alert-danger py-2 mb-0">{error}</div>}
            </div>

            <div className="modal-footer">
              <button type="button" className="btn btn-light" onClick={onCancel} disabled={busy}>
                Annuler
              </button>
              <button type="button" className="btn crop-modal__accept" onClick={accept} disabled={busy || !area}>
                {busy && <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />}
                Valider la photo
              </button>
            </div>
          </div>
        </div>
      </div>
      <div className="modal-backdrop show" />
    </>
  );
}
