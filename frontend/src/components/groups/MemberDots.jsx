import "./MemberDots.css";

/** "●●●○ 3/4 membres" — dots are capped so big groups stay compact. */
export default function MemberDots({ membres, quota, label = true }) {
  const shown = Math.min(quota, 10);
  const filled = Math.round((Math.min(membres, quota) / quota) * shown);
  return (
    <span className="mdots">
      <span className="mdots__dots" aria-hidden="true">
        {Array.from({ length: shown }, (_, i) => (
          <b key={i} className={i < filled ? "is-filled" : ""} />
        ))}
      </span>
      {label && (
        <span>
          {membres}/{quota} membres
        </span>
      )}
    </span>
  );
}
