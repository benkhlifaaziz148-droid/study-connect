/** Fixed output size of the profile photo (must match PhotoStorage::SIZE on the backend). */
export const PHOTO_SIZE = 400;

function loadImage(src) {
  return new Promise((resolve, reject) => {
    const img = new Image();
    img.onload = () => resolve(img);
    img.onerror = () => reject(new Error("Image illisible."));
    img.src = src;
  });
}

/**
 * Cuts the selected area (pixels, from react-easy-crop) out of the image and
 * scales it to exactly PHOTO_SIZE x PHOTO_SIZE. Returns a JPEG File.
 */
export async function cropToSquare(imageSrc, area, size = PHOTO_SIZE) {
  const img = await loadImage(imageSrc);
  const canvas = document.createElement("canvas");
  canvas.width = size;
  canvas.height = size;

  const ctx = canvas.getContext("2d");
  ctx.fillStyle = "#fff"; // white behind transparent PNGs
  ctx.fillRect(0, 0, size, size);
  ctx.imageSmoothingQuality = "high";
  ctx.drawImage(img, area.x, area.y, area.width, area.height, 0, 0, size, size);

  const blob = await new Promise((resolve) => canvas.toBlob(resolve, "image/jpeg", 0.9));
  if (!blob) throw new Error("Recadrage impossible.");
  return new File([blob], "photo.jpg", { type: "image/jpeg" });
}
