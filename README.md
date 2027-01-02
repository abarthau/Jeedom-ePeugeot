<p align="center"><img src="docs/images/banner.png" alt="e-Peugeot, le plugin Jeedom des véhicules électriques Peugeot"></p>

<h1 align="center">Jeedom – e-Peugeot</h1>

<p align="center">
  <a href="https://github.com/abarthau/Jeedom-ePeugeot/tags"><img src="https://img.shields.io/github/v/tag/abarthau/Jeedom-ePeugeot?label=version" alt="Version"></a>
  <a href="https://github.com/abarthau/Jeedom-ePeugeot/actions/workflows/tests.yml"><img src="https://github.com/abarthau/Jeedom-ePeugeot/actions/workflows/tests.yml/badge.svg?branch=main" alt="Tests"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/licence-GPL%20v3-blue.svg" alt="Licence GPL v3"></a>
  <img src="https://img.shields.io/badge/Jeedom-4.2%2B-green.svg" alt="Jeedom 4.2+">
  <img src="https://img.shields.io/badge/Debian-11%2B-red.svg" alt="Debian 11+">
</p>

<p align="center">
  Plugin Jeedom <b>gratuit</b> pour les véhicules électriques Peugeot : e-Rifter, e-208, e-2008, e-Partner...<br>
  📖 <a href="docs/fr_FR/index.md">Documentation</a> · <a href="docs/fr_FR/changelog.md">Changelog</a> · <a href="https://github.com/abarthau/Jeedom-ePeugeot/issues">Signaler un problème</a>
</p>

## Fonctionnalités

- **Informations** : batterie, autonomie, charge, énergie et santé de la batterie, position, portes, kilométrage, température extérieure, batterie 12 V, dernier trajet, entretien, contrôle technique, alertes.
- **Commandes** : charge, heure de charge, limite de charge en %, climatisation, programmes de préconditionnement, verrouillage, feux, klaxon, réveil du véhicule. Chacune est expliquée, et rangée dans un onglet par thème.
- **Temps réel** : verrouillage, portes, branchement, charge et climatisation sont mis à jour dès que Peugeot les transmet.
- **Trajets et recharges** : carte, historique, batterie et autonomie avant et après chaque recharge, import de fichiers CSV, dont l'export de l'application Peugeot.
- **Bilans par mois et par année** : distance, coût aux 100 km, consommation selon la température, économies par rapport au carburant d'après les prix moyens mensuels en France, part des heures creuses, santé de la batterie.
- **Coût des recharges** : domicile avec heures creuses, compteur de la prise, prix qui changent sans toucher au passé, services publics, relevé automatique des comptes EVC-net (Electro-Mob...) et import CSV.
- **Notifications** : fin de charge et contrôle technique, par la commande de votre choix.
- **Équipement pour le compte de recharge** : recharge en cours, dernière recharge, énergie et coût du mois et de l'année.
- **Tuile dédiée** : photo, niveau, état de la charge, boutons, limite de charge et arrêt en fin d'heures creuses.
- **Widgets pour les Designs** : huit modèles à fond transparent, du simple bandeau au widget complet et aux graphiques des bilans, avec les photos Peugeot du véhicule.

Seules les informations réellement fournies par le véhicule sont créées.

## Aperçu

### La tuile du Dashboard

<p align="center"><img src="docs/images/tile.gif" alt="Tuile : arrêt de la charge en fin d'heures creuses, climatisation et batterie qui se remplit"></p>

### Des widgets transparents pour les Designs

<p align="center"><img src="docs/images/widgets.gif" alt="Jauge batterie, charge, climatisation, coût du mois, silhouette et bandeau compact"></p>

<p align="center"><img src="docs/images/widget-report.png" width="640" alt="Le widget Bilans, avec les coûts, les distances et les graphiques par mois"></p>

<p align="center"><img src="docs/images/widget-full.png" width="420" alt="Le widget complet, avec toutes les infos et commandes"></p>

Le widget se choisit dans l'interface, avec un aperçu immédiat :

<p align="center"><img src="docs/images/widget-choice.gif" width="550" alt="Choix du widget et de la couleur du texte"></p>

### Trajets, recharges et coûts

<p align="center"><img src="docs/images/panel.gif" width="840" alt="Panneau : bilans par mois et par année, carte des trajets et liste des recharges"></p>

<p align="center"><img src="docs/images/balance.png" width="800" alt="Onglet Bilans : distance, coûts, consommation et température, économies, heures creuses, santé de la batterie"></p>

Le panneau s'ouvre aussi sur téléphone, dans l'application Jeedom :

<p align="center"><img src="docs/images/mobile.png" width="860" alt="Le panneau sur téléphone : bilans, trajets, recharges et véhicule"></p>

### Des commandes rangées et expliquées

<p align="center"><img src="docs/images/commands.png" width="800" alt="Les commandes du véhicule réparties en onglets par thème"></p>

Captures réalisées avec des données simulées. Fond de carte © contributeurs OpenStreetMap.

## Ce qu'il faut

- Un compte **MyPeugeot** avec le véhicule déjà visible dans l'application.
- Pour les commandes : le service **E-Remote** ou **Connect Plus** actif. Le verrouillage, les feux et le klaxon demandent Connect Plus ou Remote Control.
- Jeedom 4.2 ou plus récent, Debian 11 ou plus récent, et un accès à Internet.

## Installation depuis GitHub

1. Dans Jeedom, **Réglages → Système → Configuration → Mises à jour/Market** : activez la source **GitHub**.
2. **Plugins → Gestion des plugins → Ajouter depuis une autre source** :
   - Type de source : `GitHub`
   - ID logique du plugin : `epeugeot`
   - Utilisateur ou organisation du dépôt : `abarthau`
   - Nom du dépôt : `Jeedom-ePeugeot`
   - Branche : `main`
3. Activez le plugin, installez les dépendances, démarrez le démon, puis suivez la [connexion du compte](docs/fr_FR/index.md).

Installation manuelle : copiez ce dépôt dans `/var/www/html/plugins/epeugeot` (nom obligatoire), puis donnez-le à `www-data`.

## Limites

Peugeot n'offre pas d'API aux particuliers. Le plugin suit le même chemin que l'application MyPeugeot : Peugeot peut le modifier sans prévenir.

## Tests

Les tests exécutent le vrai code face à des serveurs Peugeot simulés :

```
pip install -r resources/requirements.txt
python -m unittest discover tests
php tests/run.php
```

Les tests PHP demandent l'extension `pdo_sqlite`.

## Licence et mentions

GPL v3. Projet indépendant, sans lien avec Peugeot ni Stellantis, dont les marques leur appartiennent.
Le protocole est repris de deux projets libres : [psa_car_controller](https://github.com/flobz/psa_car_controller) (GPL v3), notamment pour les codes OTP, et [homeassistant-stellantis-vehicles](https://github.com/andreadegiovine/homeassistant-stellantis-vehicles) (MIT), notamment pour les paramètres de l'application par pays (`peugeot_apps.json`).
La lecture des portails EVC-net s'appuie sur [ha-evcnet](https://github.com/bgoncal/ha-evcnet) et [homeassistant-evcnet](https://github.com/Platzii/homeassistant-evcnet) (MIT). Plusieurs idées du panneau viennent de psa_car_controller et de [plugin_peugeotcars](https://github.com/lelas33/plugin_peugeotcars).
La carte utilise [Leaflet](https://leafletjs.com) 1.7.1 (BSD 2 clauses) et les données d'[OpenStreetMap](https://www.openstreetmap.org/copyright) (ODbL).
