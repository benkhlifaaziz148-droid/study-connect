import { useRef, useState } from "react";
import Avatar from "./Avatar.jsx";
import PhotoCropModal from "../PhotoCropModal.jsx";
import { CameraIcon } from "../Icons.jsx";
import { uploadPhoto } from "../../api/auth.js";
import { parseApiError } from "../../api/client.js";
import { PHOTO_SIZE } from "../../utils/cropImage.js";
import "./ProfilePhotoEditor.css";

const ACCEPTED = ["image/jpeg", "image/png", "image/webp"];
const MAX_ORIGINAL_MB = 10;

/**
 * changerPhoto(): pick → crop (preview in the modal) → upload to POST /api/me/photo right away.
 * The photo can be replaced, never removed (it is required).
 */
export default function ProfilePhotoEditor({ etudiant, onUploaded }) {
  const inputRef = useRef(null);
  const [source, setSource] = useState(null);
  const [uploading, setUploading] = useState(false);
  const [message, setMessage] = useState({ type: "", text: "" });

  const close = () => {
    if (source) URL.revokeObjectURL(source);
    setSource(null);
  };

  const onFile = (e) => {
    const file = e.target.files?.[0];
    e.target.value = "";
    if (!file) return;
    if (!ACCEPTED.includes(file.type)) return setMessage({ type: "error", text: "Formats acceptés : JPG, PNG ou WEBP." });
    if (file.size > MAX_ORIGINAL_MB * 1024 * 1024)
      return setMessage({ type: "error", text: `L’image ne doit pas dépasser ${MAX_ORIGINAL_MB} Mo.` });
    setMessage({ type: "", text: "" });
    setSource(URL.createObjectURL(file));
  };

  const onConfirm = async (file) => {
    close();
    setUploading(true);
    setMessage({ type: "", text: "" });
    try {
      onUploaded(await uploadPhoto(file));
      setMessage({ type: "success", text: "Photo mise à jour." });
    } catch (err) {
      const { fields, message: msg } = parseApiError(err);
      setMessage({ type: "error", text: fields.photo || msg });
    } finally {
      setUploading(false);
    }
  };

  return (
    <div className="photo-editor">
      <div className="photo-editor__avatar">
        <Avatar etudiant={etudiant} size={88} ring />
        {uploading && (
          <span className="photo-editor__overlay" role="status">
            <span className="spinner-border spinner-border-sm" aria-hidden="true" />
            <span className="visually-hidden">Envoi de la photo…</span>
          </span>
        )}
      </div>
      <div>
        <button type="button" className="photo-editor__btn" onClick={() => inputRef.current?.click()} disabled={uploading}>
          <CameraIcon width={14} height={14} />
          {uploading ? "Envoi…" : "Changer la photo"}
        </button>
        <p className={`photo-editor__hint ${message.type ? `is-${message.type}` : ""}`} aria-live="polite">
          {message.text || `JPG, PNG ou WEBP · recadrée en ${PHOTO_SIZE} × ${PHOTO_SIZE} px`}
        </p>
      </div>

      <input ref={inputRef} type="file" accept={ACCEPTED.join(",")} hidden onChange={onFile} />
      {source && <PhotoCropModal imageSrc={source} onCancel={close} onConfirm={onConfirm} />}
    </div>
  );
}
