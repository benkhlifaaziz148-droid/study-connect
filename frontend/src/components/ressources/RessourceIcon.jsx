import { fileStyle } from "../../utils/files.js";
import "./RessourceItem.css";

/** Type badge (PDF, ZIP, PPTX, LIEN…) like the dashboard design. */
export default function RessourceIcon({ ressource, size = 40 }) {
  const s = fileStyle(ressource);
  return (
    <span className="ritem__icon" style={{ width: size, height: size, color: s.color, background: s.bg }} aria-hidden="true">
      {s.label}
    </span>
  );
}
