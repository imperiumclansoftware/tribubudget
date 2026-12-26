# Journal des versions

## 0.8.0 — 2026-12-26

**Des budgets et des projets pour les ados.**

- **Budgets d’un ado** : chaque ado a ses propres catégories (*Sorties*, *Repas et snacks*, *Argent de poche*…),
  à part de celles du foyer, et leur fixe un plafond mensuel dans *Mes budgets*. Seuls ses comptes y comptent.
- **Projets d’un ado** : dans *Mes projets*, son épargne finance ses projets par ordre de priorité, comme ceux
  du foyer. Son compte d’épargne peut avoir un plancher (*Comptes*).
- **Suivi de ses opérations** : catégorie sur chaque opération, filtre par catégorie, total des revenus et des
  dépenses, opérations récurrentes (forfait, abonnements) et virements comptés dans un de ses budgets.
- **Les parents** retrouvent ces pages dans *Famille*, *Voir les comptes*, et peuvent tout y modifier. L’ado ne
  modifie pas les opérations récurrentes créées par ses parents.
- L’argent de poche versé à un ado est classé tout seul ; une dépense remboursée ne pèse plus sur son budget.
- Un compte qui change de titulaire garde le classement de ses opérations quand une catégorie du même nom
  existe chez le nouveau titulaire.
- **Reste prévu fin du mois** : il ne porte plus que sur les comptes courants du foyer et tient compte des
  virements reçus d’un autre compte (épargne, espèces, ado) ou émis vers lui. Ce qui est payé depuis un
  autre compte n’y entre plus, mais entame toujours le budget de sa catégorie.
- **Correctifs de sécurité** : Symfony 8.1.15 et NelmioSecurityBundle 3.9.1 corrigent plusieurs failles publiées
  en décembre 2026, dont certaines de gravité haute.

Mise à jour depuis 0.7.1 : rien à faire, la base est mise à jour au démarrage du conteneur. Les ados déjà
inscrits reçoivent leurs catégories de départ. Le reste prévu peut changer, puisqu’il ne porte plus que sur les
comptes courants.

## 0.7.1 — 2026-11-11

**Un résumé des opérations juste.**

- *Opérations* : le résumé « Revenus / Dépenses » ne compte plus les virements, comme le tableau de bord
  (un virement de 200 € y apparaissait en revenu et en dépense). Filtré sur une catégorie, il compte les
  virements rattachés à son budget.

Mise à jour depuis 0.7.0 : rien à faire.

## 0.7.0 — 2026-11-11

**Les virements dans les budgets.**

- **Virements dans un budget** : un virement depuis un compte du foyer peut compter dans un budget, par
  exemple « Économies » (*Compter dans le budget*). La somme compte dans ce budget, les dépenses par
  catégorie et le reste prévu, sans devenir une dépense du mois.

Mise à jour depuis 0.6.1 : rien à faire, la base est mise à jour au démarrage du conteneur.

## 0.6.1 — 2026-11-10

**Correctifs de sécurité de l’image.**

- SQLite 3.54.1 dans l’image Docker : corrige trois failles de gravité haute de la bibliothèque
  (CVE-2026-119373, CVE-2026-119374, CVE-2026-119379), qu’Alpine 3.24 n’a pas encore publiées. TribuBudget
  n’utilise pas SQLite (PostgreSQL), mais PHP en dépend.
- CVE-2026-119586 reste signalée par certains scanners : elle touche l’outil en ligne de commande `sqlite3`,
  absent de l’image, et n’a pas encore de correctif.

Mise à jour depuis 0.6.0 : rien à faire.

## 0.6.0 — 2026-11-10

**Une connexion plus sûre.**

- **Session au lieu de jeton** : la connexion tient dans un cookie que les scripts de la page ne peuvent pas
  lire, et plus rien n’est gardé dans le navigateur. Se déconnecter ferme vraiment la session, et changer un
  mot de passe déconnecte les autres appareils du membre. On reste connecté 7 jours, comme avant.
- **Mots de passe** des parents et des ados : 12 caractères au moins, pas trop faciles à deviner, et refusés
  s’ils figurent dans des fuites de données connues. Les mots de passe actuels restent valables ; la règle
  s’applique au prochain changement. Les enfants gardent leur code de 4 à 12 chiffres.
- **Mot de passe oublié par le seul parent** : `docker exec -it tribubudget console app:user:reset-password
  <identifiant>`.
- **Journal de sécurité** (`docker logs`) : connexions réussies ou ratées, refus d’accès, membres créés ou
  supprimés, mots de passe changés, avec l’adresse IP.
- **En-têtes de sécurité** : politique de contenu stricte, HSTS quand l’application est servie en HTTPS.
- **Virements** : le choix des comptes renvoyait « This value should be of type int|null » ; corrigé.

Mise à jour depuis 0.5.x : chaque membre se reconnecte une fois. Derrière un reverse proxy HTTPS sur une
adresse publique, indiquez-la dans `TRUSTED_PROXIES` (`docker/DOCKERHUB.md`). La variable `JWT_PASSPHRASE` et
le dossier `/data/jwt` ne servent plus.

## 0.5.1 — 2026-11-02

**Des messages d’erreur lisibles.**

- Les refus d’accès s’affichent en clair (« Seuls les parents ont accès aux comptes. », « Seuls les parents
  gèrent les catégories. »…) : l’application montrait « Forbidden » à leur place.
- Les messages techniques du serveur (adresse inconnue, élément introuvable), en anglais, ne s’affichent
  plus : un message générique les remplace.

Mise à jour depuis 0.5.0 : rien à faire.

## 0.5.0 — 2026-10-31

**Les véhicules de la famille.**

- **Véhicules** : plaque, marque, modèle, version, énergie, kilométrage. Marque, modèle et version viennent
  du catalogue ouvert de l’ADEME (voitures vendues neuves en France, gratuit) ; la version donne l’énergie
  et la consommation officielle. Saisie libre pour les autres véhicules.
- **Pleins** : un budget carburant mensuel par véhicule ; consommation réelle comparée à l’officielle.
- **Entretiens** : chacun prévu avec son budget ; son coût réel enregistré une fois fait. Les entretiens
  prévus (ou en retard) comptent dans le reste prévu fin du mois.
- **Icône de l’application** : la tirelire du logo, blanche sur le bleu de l’application, dans l’onglet du
  navigateur et sur l’écran d’accueil d’un téléphone (iPhone et Android).

Mise à jour depuis 0.4.0 : rien à faire, la base est mise à jour au démarrage du conteneur. Le catalogue
des modèles est demandé à l’ADEME (`data.ademe.fr`) : sans accès à Internet, les véhicules se décrivent à
la main.

## 0.4.0 — 2026-10-30

**Une image sans CVE connue.**

- Le serveur web passe de FrankenPHP à **nginx et PHP-FPM** (paquets Alpine et image PHP officielle). Le
  binaire FrankenPHP embarquait des bibliothèques Go signalées par les scanners sans correctif disponible
  (`go-jose` v3 : une CVE haute, deux moyennes), bien qu’inutilisées ici (HTTPS automatique désactivé).
  L’image ne contient plus aucun binaire Go : aucune CVE connue, toutes sévérités confondues.
- Rien ne change pour l’application ni pour les données. Les processus maîtres de nginx et PHP-FPM
  démarrent en root, leurs workers tournent en `www-data`.

Mise à jour depuis 0.3.x : rien à faire ; les dossiers `caddy` et `caddy-config` du volume `/data` ne
servent plus et peuvent être supprimés.

## 0.3.1 — 2026-10-30

**Correctifs de sécurité de l’image.**

- L’image applique les correctifs de sécurité d’Alpine publiés depuis l’image de base : `curl` 8.23.0
  (CVE-2026-92392, use-after-free lors d’un envoi HTTP/2).

## 0.3.0 — 2026-10-30

**Les ados et leurs comptes, le pointage et le reste prévu.**

- **Profil ado** : connexion par mot de passe ; un *Compte courant* et une *Épargne* à lui dès sa création,
  en dehors du budget du foyer (solde, chiffres du mois, budgets, projets), montrés à part au tableau de bord.
- L’ado note ses revenus et dépenses et vire entre ses comptes ; les parents voient tout, notent aussi des
  opérations, font des virements depuis ou vers le foyer et règlent son argent de poche, versé sur son
  compte courant.
- **Demandes de remboursement** : l’ado demande le remboursement d’une dépense ; accepté, le montant est
  crédité sur son compte et enregistré comme dépense du foyer dans la catégorie choisie. Les ados font aussi
  les demandes d’avance et d’achat.
- **Pointage** des opérations sur le relevé de la banque : une case par opération, et le solde pointé de
  chaque compte.
- **Reste prévu fin du mois** au tableau de bord : revenus reçus et à venir, moins budgets, récurrentes hors
  budgets, argent de poche à verser et autres dépenses du mois.
- *Comptes* : comptes regroupés par titulaire, champ *Titulaire* ; modifier un compte d’épargne garde son
  plancher (il était effacé).

Mise à jour depuis 0.2.0 : rien à faire, la base est mise à jour au démarrage du conteneur (comptes des ados,
demandes de remboursement, pointage).

## 0.2.0 — 2026-10-28

**Image tout-en-un et page d’installation.**

- **Image Docker tout-en-un** : l’application, sa base PostgreSQL 16 et le planificateur des échéances dans un
  seul conteneur, sans aucun réglage : `docker run -d --name tribubudget -p 8080:80 -v tribubudget:/data
  iemperor/tribubudget`. Au premier lancement, les secrets (`APP_SECRET`, `JWT_PASSPHRASE`, mot de passe de la
  base), la base et les clés de connexion sont créés dans le volume `/data`. Arrêt propre de la base.
- **Page d’installation** à la première visite : elle demande le code d’installation affiché dans les journaux du
  serveur (`docker logs tribubudget`), puis crée la famille et son premier compte parent.
- **Une instance = une famille** : l’inscription libre est supprimée ; les parents ajoutent les autres membres.
- Budgets : boutons créer et supprimer (aussi dans 0.1.0).

Mise à jour depuis 0.1.0 : la base séparée reste utilisable en gardant `DATABASE_URL` (et `APP_SECRET`,
`JWT_PASSPHRASE`) dans le compose ; le service `scheduler` devient facultatif.

## 0.1.0 — 2026-10-28

Première version de TribuBudget, le budget de toute la famille.

- **Deux profils** : les parents gèrent tout ; les enfants voient leur tirelire (argent de poche), notent leurs
  dépenses et font des demandes. Connexion des enfants par code, freinée après 5 essais ratés.
- **Comptes et opérations** : comptes courants, d’épargne et espèces ; revenus et dépenses par catégorie,
  filtrés par mois, compte et catégorie.
- **Virements** entre les comptes de la famille, sans fausser les revenus et les dépenses.
- **Opérations récurrentes** (loyer, abonnements, salaire) : hebdomadaires, mensuelles, trimestrielles ou
  annuelles, enregistrées seules à leur date, avec date de fin facultative.
- **Budgets mensuels** par catégorie, créés (au besoin avec une nouvelle catégorie) et supprimés librement,
  dépassements signalés.
- **Projets d’épargne** rattachés à un compte d’épargne, financés par ordre de priorité au-dessus d’un
  plancher ; les projets réalisables sont mis en avant.
- **Argent de poche** automatique (chaque semaine ou chaque mois), pris sur un compte du foyer ; avances
  remboursées sur les versements suivants.
- **Tableau de bord** : solde, chiffres du mois, budgets, six derniers mois, projets réalisables,
  prochaines échéances, tirelires des enfants.
- **Interface** mobile first, du téléphone à l’écran large, thème clair ou sombre selon le système.
- **Image Docker** : application et API servies par FrankenPHP, planificateur des échéances, PostgreSQL.
