import "./GroupCard.css";

export default function GroupCard({
  tag = "MPDAM M1",
  status = "Ouvert",
  title = "Projet Dév. Web MPDAM",
  members = 3,
  capacity = 4,
}) {
  return (
    <article className="group-card">
      <span className="group-card__tape" aria-hidden="true" />
      <div className="group-card__top">
        <span className="group-card__tag">{tag}</span>
        <span className="group-card__status">
          <i aria-hidden="true" /> {status}
        </span>
      </div>
      <h3 className="group-card__title">{title}</h3>
      <div className="group-card__bottom">
        <div className="group-card__members">
          <span className="group-card__dots" aria-hidden="true">
            {Array.from({ length: capacity }, (_, i) => (
              <b key={i} className={i < members ? "is-filled" : ""} />
            ))}
          </span>
          <span>
            {members}/{capacity} membres
          </span>
        </div>
        <button type="button" className="group-card__join">
          Rejoindre
        </button>
      </div>
    </article>
  );
}
