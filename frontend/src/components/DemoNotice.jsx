import { InfoIcon } from "./Icons.jsx";
import "./DemoNotice.css";

export default function DemoNotice({ email, password }) {
  return (
    <aside className="demo">
      <InfoIcon width={14} height={14} className="demo__icon" />
      <div>
        <strong>Compte de démonstration</strong>
        <p>
          {email}, mot de passe {password}
        </p>
      </div>
    </aside>
  );
}
