import Logo from "./Logo.jsx";
import Checklist from "./Checklist.jsx";
import GroupCard from "./GroupCard.jsx";
import "./HeroPanel.css";

export default function HeroPanel() {
  return (
    <aside className="hero">
      <div className="hero__inner">
        <Logo />

        <div className="hero__copy">
          <h1 className="hero__title">
            Trouvez votre groupe
            <br />
            de projet à l’ISET Rades
          </h1>
          <p className="hero__lead">
            Créez ou rejoignez un groupe, partagez vos cours et organisez vos
            révisions, de la L1 au M2.
          </p>
        </div>

        <Checklist />

        <div className="hero__card">
          <GroupCard />
        </div>

        <footer className="hero__footer">
          ISET Rades, département Technologies de l’Informatique
        </footer>
      </div>
    </aside>
  );
}
