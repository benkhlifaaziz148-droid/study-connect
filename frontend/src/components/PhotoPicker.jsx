import { useEffect, useMemo, useRef, useState } from "react";
import PhotoCropModal from "./PhotoCropModal.jsx";
import { CameraIcon, UserIcon } from "./Icons.jsx";
import { PHOTO_SIZE } from "../utils/cropImage.js";
import "./PhotoPicker.css";

const ACCEPTED = ["image/jpeg", "image/png", "image/webp"];
const MAX_ORIGINAL_MB = 10;

/**
 * Profile photo (required): pick a file → crop it in the modal → preview.
 * `value` is the cropped 400x400 File (or null), `onChange` receives the new value.
 */
export default function PhotoPicker({ value, onChange, error }) {
  const inputRef = useRef(null);
  const [source, setSource] = useState(null); // object URL of the original, while cropping
  const [localError, setLocalError] = useState("");

  // Preview URL of the cropped file; freed when it changes or the component unmounts.
  const preview = useMemo(() => (value ? URL.createObjectURL(value) : null), [value]);
  useEffect(() => () => preview && URL.revokeObjectURL(preview), [preview]);

  const closeCropper = () => {
    if (source) URL.revokeObjectURL(source);
    setSource(null);
  };

  const onFile = (e) => {
    const file = e.target.files?.[0];
    e.target.value = ""; // allow picking the same file again
    if (!file) return;
    if (!ACCEPTED.includes(file.type)) {
      setLocalError("Formats acceptés : JPG, PNG ou WEBP.");
      return;
    }
    if (file.size > MAX_ORIGINAL_MB * 1024 * 1024) {
      setLocalError(`L’image ne doit pas dépasser ${MAX_ORIGINAL_MB} Mo.`);
      return;
    }
    setLocalError("");
    setSource(URL.createObjectURL(file));
  };

  const shownError = localError || error;

  return (
    <div className="photo">
      <div className={`photo__avatar ${preview ? "has-image" : ""} ${shownError && !preview ? "is-invalid" : ""}`}>
        {preview ? <img src={preview} alt="Aperçu de votre photo de profil" /> : <UserIcon width={26} height={26} />}
      </div>

      <div className="photo__body">
        <span className="photo__label">
          Photo de profil <span className="photo__required" aria-hidden="true">*</span>
        </span>
        <div className="photo__actions">
          <button type="button" className="photo__btn" onClick={() => inputRef.current?.click()}>
            <CameraIcon width={13} height={13} />
            {value ? "Changer" : "Ajouter une photo"}
          </button>
          {value && (
            <button type="button" className="photo__remove" onClick={() => onChange(null)}>
              Retirer
            </button>
          )}
        </div>
        <p className={`photo__hint ${shownError ? "is-error" : ""}`}>
          {shownError || `Obligatoire · JPG, PNG ou WEBP · recadrée en ${PHOTO_SIZE} × ${PHOTO_SIZE} px`}
        </p>
      </div>

      <input ref={inputRef} type="file" accept={ACCEPTED.join(",")} hidden onChange={onFile} />

      {source && (
        <PhotoCropModal
          imageSrc={source}
          onCancel={closeCropper}
          onConfirm={(file) => {
            onChange(file);
            closeCropper();
          }}
        />
      )}
    </div>
  );
}
