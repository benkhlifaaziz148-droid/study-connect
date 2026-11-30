/** Same rules as the backend (backend/src/Service/RessourceFileStorage.php). */
export const RESSOURCE_MAX_BYTES = 10 * 1024 * 1024;
export const RESSOURCE_EXTENSIONS = ["pdf", "docx", "pptx", "zip", "jpg", "jpeg", "png", "webp"];
export const RESSOURCE_ACCEPT = RESSOURCE_EXTENSIONS.map((e) => `.${e}`).join(",");

export const extensionOf = (name = "") => name.split(".").pop().toLowerCase();

/** "1,4 Mo", "320 Ko" */
export function formatSize(bytes) {
  if (bytes == null) return "";
  if (bytes < 1024) return `${bytes} o`;
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} Ko`;
  return `${(bytes / (1024 * 1024)).toLocaleString("fr-FR", { maximumFractionDigits: 1 })} Mo`;
}

/** Icon style per file type, like the dashboard design (PDF red, ZIP ochre, PPTX orange…). */
const STYLES = {
  pdf: { label: "PDF", color: "#d64545", bg: "#fdecec" },
  docx: { label: "DOCX", color: "#2f6bd8", bg: "#e7effd" },
  pptx: { label: "PPTX", color: "#e0742a", bg: "#fdf0e6" },
  zip: { label: "ZIP", color: "#a8801a", bg: "#fbf3dc" },
  jpg: { label: "IMG", color: "#2b9a8a", bg: "#e3f5f2" },
  jpeg: { label: "IMG", color: "#2b9a8a", bg: "#e3f5f2" },
  png: { label: "IMG", color: "#2b9a8a", bg: "#e3f5f2" },
  webp: { label: "IMG", color: "#2b9a8a", bg: "#e3f5f2" },
  lien: { label: "LIEN", color: "#5a4fd8", bg: "#ecebfd" },
};

export const fileStyle = (ressource) =>
  ressource.type === "LIEN" ? STYLES.lien : STYLES[ressource.fichier?.extension] ?? { label: "FICHIER", color: "#5c6490", bg: "#eef0f6" };

/** Client-side check before uploading (the server checks the real content again). */
export function checkRessourceFile(file) {
  if (!file) return "Choisissez un fichier.";
  if (!RESSOURCE_EXTENSIONS.includes(extensionOf(file.name))) return "Formats acceptés : PDF, DOCX, PPTX, ZIP, JPG, PNG ou WEBP.";
  if (file.size > RESSOURCE_MAX_BYTES) return `Le fichier fait ${formatSize(file.size)} : 10 Mo maximum.`;
  return "";
}
