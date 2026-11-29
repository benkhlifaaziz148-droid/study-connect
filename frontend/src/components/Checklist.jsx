import { CheckIcon } from "./Icons.jsx";
import "./Checklist.css";

const ITEMS = [
  {
    done: true,
    content: (
      <>
        PFE : trouver <mark>2 membres</mark> qui codent en Symfony
      </>
    ),
  },
  { done: false, content: "Réviser CCNA jeudi 14h, salle TI9" },
  { done: false, content: "Partager le corrigé de l’examen BI" },
];

export default function Checklist() {
  return (
    <ul className="checklist">
      {ITEMS.map((item, i) => (
        <li key={i} className="checklist__item">
          <span
            className={`checklist__box ${item.done ? "is-done" : ""}`}
            aria-hidden="true"
          >
            {item.done && <CheckIcon width={12} height={12} />}
          </span>
          <span className="checklist__text">{item.content}</span>
        </li>
      ))}
    </ul>
  );
}
