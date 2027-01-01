# À quoi sert chaque commande

[Retour à la documentation](index.md)

Une **info** donne une valeur, une **action** envoie un ordre. Pour les infos oui/non, 1 veut dire oui et 0 veut dire non.

Ces explications sont aussi dans le plugin : ouvrez votre véhicule, puis l'onglet **Commandes**.

## Le véhicule

### Batterie

| Commande | Type | Explication |
|---|---|---|
| Batterie (%) | Info | Niveau de la grande batterie, celle qui fait rouler la voiture. |
| Autonomie (km) | Info | Distance que la voiture pense pouvoir encore parcourir. |
| Énergie dans la batterie (kWh) | Info | Énergie qui reste dans la grande batterie. |
| Capacité de la batterie (kWh) | Info | Énergie que peut contenir la grande batterie, selon Peugeot. |
| Santé de la batterie (%) | Info | Usure de la grande batterie : 100 % quand elle est neuve, puis la valeur baisse lentement avec les années. |
| Santé batterie (résistance) (%) | Info | Autre mesure de l'usure de la grande batterie, donnée par Peugeot. La santé de la batterie est plus parlante. |
| Batterie 12 V (%) | Info | Niveau de la petite batterie, celle des portes et de l'électronique. Trop basse, la voiture ne répond plus à distance. |

### Charge

| Commande | Type | Explication |
|---|---|---|
| Branchée | Info | 1 si le câble de charge est branché à la voiture, même si elle ne charge pas. |
| En charge | Info | 1 si la voiture est en train de charger. |
| Démarrer la charge | **Action** | Lance la charge tout de suite. Le câble doit être branché. |
| Arrêter la charge | **Action** | Arrête la charge. La voiture passe en charge différée : si elle reste branchée, elle reprendra à l'heure différée. |
| État de la charge | Info | État en clair : en charge, terminée, arrêtée, inactive ou en échec. |
| Type de charge | Info | Lente sur une prise ou une borne classique, rapide sur une borne à courant continu. |
| Vitesse de charge (km/h) | Info | Kilomètres d'autonomie gagnés par heure de charge. |
| Temps de charge restant (min) | Info | Temps estimé par la voiture avant la charge complète. Il ne tient pas compte de la limite choisie dans Jeedom. |
| Fin de charge estimée | Info | Date et heure prévues de la fin de la charge. |
| Charge terminée | Info | 1 quand la charge est finie ou que la limite choisie est atteinte. Revient à 0 quand vous débranchez ou à la charge suivante. |
| Heure de charge différée | Info | Heure réglée dans la voiture. Elle est donnée même prise débranchée : regardez Charge programmée pour savoir si la charge partira. |
| Charge programmée | Info | 1 si la prise est branchée et que la voiture attend l'heure réglée pour charger toute seule. |
| Départ de la charge | Info | La même chose en clair : programmée à 22:30, prise non branchée, en charge, charge terminée, ou départ non confirmé. |
| Programmer la charge | **Action** | Change l'heure de la charge différée. Écrivez l'heure dans le message, par exemple 22:30. |
| Limite de charge (%) | Info | Niveau auquel Jeedom arrêtera la charge. 100 % : pas de limite. |
| Régler la limite de charge | **Action** | Choisit ce niveau. Jeedom doit rester allumé, et la charge peut le dépasser de quelques pour cent. |
| Arrêt en fin d'heures creuses | Info | 1 si Jeedom doit arrêter la charge à la fin des prochaines heures creuses. |
| Arrêt en fin d'heures creuses : heure | Info | Date et heure de cet arrêt. |
| Arrêter la charge en fin d'heures creuses | **Action** | Demande l'arrêt de la charge à la fin des prochaines heures creuses. Ne sert qu'une fois. |
| Annuler l'arrêt en fin d'heures creuses | **Action** | Annule cette demande : la charge continuera normalement. |
| Limite de charge du véhicule | Info | Limite de charge gérée par la voiture elle-même, si votre modèle la propose. |
| Charge limitée (véhicule) | **Action** | Demande à la voiture sa charge limitée, pour les trajets de tous les jours. Certains modèles ne la proposent pas. |
| Charge complète (véhicule) | **Action** | Demande à la voiture une charge complète, avant un long trajet. Certains modèles ne la proposent pas. |

### Coûts de recharge

| Commande | Type | Explication |
|---|---|---|
| Dernière recharge : énergie (kWh) | Info | Énergie prise par la dernière recharge, pertes comprises. Mesurée si vous avez choisi le compteur de la prise, sinon estimée. |
| Dernière recharge : coût (€) | Info | Prix de la dernière recharge : facturé par le service, ou calculé avec vos tarifs. |
| Coût des recharges du mois (€) | Info | Total des recharges depuis le début du mois, à la maison et ailleurs. |
| Recharges à la maison du mois : énergie (kWh) | Info | Énergie rechargée à la maison depuis le début du mois. |
| Recharges à la maison du mois : coût (€) | Info | Part du coût du mois rechargée à la maison. |
| Coût des recharges de l'année (€) | Info | Total des recharges depuis le 1er janvier, à la maison et ailleurs. |
| Recharges à la maison de l'année : énergie (kWh) | Info | Énergie rechargée à la maison depuis le 1er janvier. |
| Recharges à la maison de l'année : coût (€) | Info | Part du coût de l'année rechargée à la maison. |

### Climatisation

| Commande | Type | Explication |
|---|---|---|
| Climatisation | Info | 1 si la climatisation lancée à distance tourne. |
| Démarrer la climatisation | **Action** | Chauffe ou refroidit l'habitacle avant le départ. La voiture doit être à l'arrêt, verrouillée et assez chargée. |
| Arrêter la climatisation | **Action** | Arrête la climatisation lancée à distance. |
| État de la climatisation | Info | État en clair : en marche, arrêtée, terminée ou en échec. |
| Programmes de climatisation | Info | Horaires de climatisation enregistrés dans la voiture ou l'application Peugeot. |
| Température extérieure (°C) | Info | Température mesurée par la voiture. Elle date de sa dernière mise à jour. |

### Portes

| Commande | Type | Explication |
|---|---|---|
| Verrouillée | Info | 1 si toutes les portes sont verrouillées. |
| Verrouiller | **Action** | Verrouille les portes à distance. |
| Déverrouiller | **Action** | Déverrouille les portes à distance, après confirmation. Attention : la voiture reste ouverte. |
| Alarme active | Info | 1 si l'alarme de la voiture est activée. |
| Ouvrants ouverts | Info | Nombre de portes ouvertes, coffre compris. 0 : tout est fermé. |
| Porte conducteur | Info | 1 si la porte du conducteur est ouverte. |
| Porte passager | Info | 1 si la porte du passager avant est ouverte. |
| Porte arrière gauche | Info | 1 si la porte arrière gauche est ouverte. |
| Porte arrière droite | Info | 1 si la porte arrière droite est ouverte. |
| Coffre | Info | 1 si le coffre est ouvert. |
| Lunette arrière | Info | 1 si la vitre du hayon est ouverte. |
| Toit ouvrant | Info | 1 si le toit ouvrant est ouvert. |

### Feux et klaxon

| Commande | Type | Explication |
|---|---|---|
| Allumer les feux | **Action** | Allume les feux une dizaine de secondes, pour retrouver la voiture. |
| Klaxonner | **Action** | Donne deux coups de klaxon, après confirmation. |
| Jour | Info | 1 si le capteur de la voiture voit la lumière du jour. |

### Conduite

| Commande | Type | Explication |
|---|---|---|
| Kilométrage (km) | Info | Kilométrage total affiché au compteur. |
| Distance du mois (km) | Info | Kilomètres parcourus depuis le début du mois. |
| Contact | Info | 1 si le contact est mis. |
| État du contact | Info | État en clair du contact : démarré, arrêté ou libre. |
| En mouvement | Info | 1 si la voiture roule. |
| Vitesse (km/h) | Info | Vitesse au moment du dernier relevé, pas en direct. |
| Mode de conduite | Info | Mode de conduite choisi, tel que Peugeot l'envoie. |
| Ceinture conducteur oubliée | Info | 1 si la voiture signale un oubli de la ceinture du conducteur. |
| Ceinture passager oubliée | Info | 1 si la voiture signale un oubli de la ceinture du passager. |

### Dernier trajet

| Commande | Type | Explication |
|---|---|---|
| Dernier trajet : distance (km) | Info | Distance du dernier trajet terminé. |
| Dernier trajet : durée (min) | Info | Durée du dernier trajet terminé. |
| Dernier trajet : énergie (kWh) | Info | Énergie consommée pendant ce trajet. |
| Dernier trajet : consommation (kWh/100km) | Info | Consommation de ce trajet, ramenée à 100 km. |
| Dernier trajet : vitesse moyenne (km/h) | Info | Distance de ce trajet divisée par sa durée. |
| Dernier trajet : vitesse maximale (km/h) | Info | Vitesse la plus haute atteinte pendant ce trajet. |
| Dernier trajet : départ | Info | Date et heure de départ de ce trajet. |
| Dernier trajet : arrivée | Info | Date et heure d'arrivée de ce trajet. |

### Position

| Commande | Type | Explication |
|---|---|---|
| Distance de la maison (km) | Info | Distance à vol d'oiseau entre la voiture et la maison. |
| À la maison | Info | 1 si la voiture est dans le rayon du domicile choisi dans la configuration. |
| Position | Info | Latitude et longitude ensemble, pour les plugins de carte ou de géolocalisation. |
| Latitude | Info | Première moitié de la position GPS. |
| Longitude | Info | Seconde moitié de la position GPS. |
| Altitude (m) | Info | Hauteur au-dessus du niveau de la mer. |
| Cap (°) | Info | Direction vers laquelle la voiture est tournée : 0 au nord, 90 à l'est, 180 au sud. |
| Date de la position | Info | Date et heure auxquelles la voiture a donné cette position. |

### Entretien et alertes

| Commande | Type | Explication |
|---|---|---|
| Alertes | Info | Nombre de voyants ou de messages d'alerte en cours. |
| Liste des alertes | Info | Texte de ces alertes. |
| Entretien dans (km) (km) | Info | Kilomètres restants avant la prochaine révision. |
| Entretien dans (jours) (j) | Info | Jours restants avant la prochaine révision. |
| Prochain contrôle technique | Info | Date limite du prochain contrôle technique, calculée d'après les dates saisies dans l'équipement. |
| Contrôle technique dans (jours) (j) | Info | Jours restants avant cette date limite. Négatif si elle est dépassée. |

### Liaison

| Commande | Type | Explication |
|---|---|---|
| Dernière mise à jour | Info | Date des données : c'est le moment où la voiture les a envoyées, pas celui où Jeedom les a lues. |
| Rafraîchir | **Action** | Relit ce que Peugeot connaît déjà, sans réveiller la voiture. |
| Réveiller le véhicule | **Action** | Demande à la voiture d'envoyer son état tout de suite. 6 fois par 20 minutes au maximum, pour ménager la batterie 12 V. |
| Dernière commande | Info | Résultat du dernier ordre envoyé : envoyé, réussi, ou raison de l'échec. La réponse peut prendre deux minutes. |
| Données disponibles | Info | 1 si la dernière lecture chez Peugeot a réussi. |
| Commandes à distance actives | Info | 1 si les commandes à distance sont activées dans le plugin et fonctionnent. |
| Mode privé | Info | 1 si le mode privé est activé dans la voiture : elle n'envoie alors plus sa position, ou plus rien. |

## Le compte de recharge

### Recharge en cours

| Commande | Type | Explication |
|---|---|---|
| Recharge en cours | Info | 1 si une recharge est en cours avec votre carte. |
| Recharge en cours : début | Info | Début de la recharge en cours. |
| Recharge en cours : durée (min) | Info | Durée de la recharge en cours. |
| Recharge en cours : énergie (kWh) | Info | Énergie délivrée jusqu'ici par la borne. |
| Recharge en cours : lieu | Info | Borne utilisée pour la recharge en cours. |

### Dernière recharge

| Commande | Type | Explication |
|---|---|---|
| Dernière recharge : date | Info | Date de la dernière recharge terminée avec votre carte. |
| Dernière recharge : durée (min) | Info | Durée de cette recharge. |
| Dernière recharge : énergie (kWh) | Info | Énergie délivrée par la borne pendant cette recharge. |
| Dernière recharge : coût (€) | Info | Prix de cette recharge, donné par le site. |
| Dernière recharge : prix du kWh (TTC) (€/kWh) | Info | Coût de cette recharge divisé par son énergie. Vide si le site ne donne qu'un prix hors taxe. |
| Dernière recharge : lieu | Info | Borne utilisée pour cette recharge. |

### Bilans

| Commande | Type | Explication |
|---|---|---|
| Ce mois : recharges | Info | Nombre de recharges avec votre carte depuis le début du mois. |
| Ce mois : énergie (kWh) | Info | Énergie de ces recharges. |
| Ce mois : coût (€) | Info | Coût de ces recharges. |
| Mois dernier : recharges | Info | Nombre de recharges avec votre carte le mois dernier. |
| Mois dernier : énergie (kWh) | Info | Énergie de ces recharges. |
| Mois dernier : coût (€) | Info | Coût de ces recharges. |
| Cette année : recharges | Info | Nombre de recharges avec votre carte depuis le 1er janvier. |
| Cette année : énergie (kWh) | Info | Énergie de ces recharges. |
| Cette année : coût (€) | Info | Coût de ces recharges. |
| Total : recharges | Info | Nombre de toutes les recharges connues du site. |
| Total : énergie (kWh) | Info | Énergie de toutes ces recharges. |
| Total : coût (€) | Info | Coût de toutes ces recharges. |

### Liaison

| Commande | Type | Explication |
|---|---|---|
| Compte connecté | Info | 1 si votre compte de recharge est bien connecté. |
| Dernier relevé | Info | Date du dernier relevé de vos recharges sur le site. |
| Relever les recharges | **Action** | Relève tout de suite vos recharges sur le site. |
