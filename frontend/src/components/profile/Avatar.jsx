import { useState } from "react";
import { initials } from "../../utils/labels.js";
import "./Avatar.css";

/** Round profile photo, with the student's initials if the image cannot be loaded. */
export default function Avatar({ etudiant, size = 40, ring = false, className = "" }) {
  const [failedSrc, setFailedSrc] = useState(null);
  const src = etudiant?.photo;
  const showImage = src && failedSrc !== src;

  return (
    <span
      className={`avatar ${ring ? "avatar--ring" : ""} ${className}`}
      style={{ width: size, height: size, fontSize: Math.round(size * 0.36) }}
    >
      {showImage ? (
        <img src={src} alt="" onError={() => setFailedSrc(src)} />
      ) : (
        <span aria-hidden="true">{initials(etudiant)}</span>
      )}
    </span>
  );
}
