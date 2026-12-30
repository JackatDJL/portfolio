# Portfolio-Embeds

Im Control Panel unter **Tools → Portfolio-Embed** steht die Vorschau mit dem
generierten iframe-Code und dem Markdown für `JackatDJL/JackatDJL`. Im Tab
**Portfolio-Embed** der Projekt-Entries lassen sich Freigabe, Reihenfolge,
Kartengröße, Farbe, Kurzbeschreibung, Demo und GitHub-Link einstellen.
Vertrauliche Entries und Entwürfe erscheinen auch bei gesetzter Freigabe nicht.
Die Produktdemos zeigen illustrative Abläufe mit bestehenden Projektbildern.

| Ausgabe | Pfad |
| --- | --- |
| Website und iframe | `/embed/portfolio` |
| README-Markdown | `/embed/portfolio/readme.md` |
| Headergrafik | `/embed/portfolio/header/{light,dark}.svg` |
| Projektgrafik | `/embed/portfolio/project/{slug}/{light,dark}.svg` |

Die Grafiken aktualisieren ihren Inhalt unter der bestehenden URL, sobald
GitHubs Bildproxy sie neu abruft. Bei Änderungen an Projektauswahl, Reihenfolge,
Slugs oder Bildbeschreibungen muss das frisch generierte Markdown ins Profil-README
übernommen werden. GitHub speichert dessen Link- und Bildstruktur als Markdown im
Repository. Die Projekttexte werden weiterhin im Control Panel gepflegt.

Die aktuellen SVGs enthalten CSS-Motion mit einer statischen Darstellung bei
reduzierter Bewegung. Das Embed liefert GitHub-Links aus der Projektkonfiguration.
Stars, Forks und Programmiersprache aus der GitHub-API sind optional und derzeit
deaktiviert.
