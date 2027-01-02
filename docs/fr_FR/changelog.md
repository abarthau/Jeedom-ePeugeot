# Changelog

## 1.3.8

- Panneau : nouvel onglet **Véhicule**, avec toutes les informations du widget complet rangées par fiches : charge, batterie, portes, conduite, coûts et entretien.
- Panneau sur téléphone : chaque onglet a maintenant son symbole, comme sur ordinateur.

## 1.3.7

- Panneau : le tableau des trajets montre la **batterie** et l'**autonomie** au départ et à l'arrivée, et le **prix moyen** de chaque trajet. Pour les anciens trajets, la batterie et l'autonomie sont reprises de l'historique de Jeedom quand il existe.
- **Tuile du Dashboard** : quand la voiture roule, un bandeau bleu animé **En route** s'affiche avec la vitesse et l'heure du relevé, et la tuile est entourée de bleu. Les réglages de charge sont masqués pendant ce temps.

## 1.3.6

- **Panneau sur téléphone** : il est maintenant accessible dans la version mobile de Jeedom et dans l'application, avec un affichage adapté aux petits écrans.
- Panneau : le tableau des recharges montre aussi l'**autonomie** avant et après chaque recharge. Pour les anciennes recharges, elle est reprise de l'historique de Jeedom quand il existe.
- **Économies par rapport au carburant** : le prix du litre peut suivre le **prix moyen de chaque mois en France**, publié par l'Insee (gazole, SP95-E10 ou SP95). Vous pouvez aussi garder vos propres prix.

## 1.3.5

- **Prix datés** : un nouveau tarif ne change plus rien au passé, ni pour les recharges, ni pour les mois estimés. Il compte à partir d'aujourd'hui ou de la date de votre choix.
- Les prix d'une ancienne période peuvent être saisis ou corrigés à part, par exemple pour des trajets importés.
- Panneau : l'onglet **Bilans** est le premier et s'ouvre par défaut.
- Correction : avec les kilomètres estimés, le total de la période **Tout** retombe sur le compteur de la voiture, affiché juste en dessous.
- Nouveau widget **Bilans** pour les Designs : les chiffres et les graphiques du panneau (coûts, coût aux 100 km, distance, énergie).
- Widget **Complet** : les mots sont de retour à côté des symboles. Une case à décocher garde les symboles seuls.
- Véhicule : les commandes sont réparties en onglets par thème (batterie, charge, coûts, climatisation, etc.).
- Panneau : **économies par rapport au carburant**, d'après la consommation d'une autre voiture et le prix du litre, à renseigner dans la configuration. Un nouveau prix ne change pas le passé.
- Panneau : part des recharges à la maison en **heures creuses** et en heures pleines, et ce que le reste aurait économisé.
- Panneau : **consommation** mois par mois, avec la température moyenne.
- Panneau : courbe de la **santé de la batterie**, si la voiture donne cette valeur.
- Bilans plus rapides : le calcul n'est refait que si une donnée a changé. Vos trajets, recharges et saisies ne sont pas modifiés.

## 1.3.4

- Widgets : les photos du véhicule en double sont retirées de la liste. Cliquez sur **Synchroniser** pour les nettoyer ; vos widgets gardent leur image.
- Panneau réorganisé : chaque case du haut a un titre, une unité et le détail maison / services. Les trajets, les recharges et les bilans ont chacun leur onglet, et la période se choisit en un clic.
- Panneau : période **Tout**, dates au choix avec une fin libre, choix retenu pour la prochaine visite, et date des premières données connues.
- Bilans : durée au choix pour les graphiques et le tableau (12 derniers mois, une année, tous les mois, comparaison des années), avec une ligne de total.
- Widget **Complet** : les boutons et les infos sont en symboles, pour un widget bien plus court. Le nom s'affiche au survol, ou d'un appui sur l'info.
- Nouvel onglet **Préconditionnement** dans la page du véhicule : lire les quatre programmes de climatisation de la voiture, les modifier et les renvoyer.
- Compteur de la prise : les charges courtes sont retrouvées, grâce au relevé fait chaque minute par le plugin. La recherche montre tout ce que le compteur a vu, et pourquoi une charge est ignorée. Option pour ajouter seul les recharges que Peugeot n'a pas signalées.
- **Import de fichiers CSV** dans le panneau : trajets exportés de l'application Peugeot, recharges d'un service, ou votre propre tableau. Le contenu s'affiche avant l'ajout, seul ce qui manque est ajouté, et l'import de trajets peut être retiré.
- Les trajets importés montrent leurs adresses dans la liste.
- **Kilomètres manquants estimés** : si un fichier importé donne le kilométrage au compteur, les mois sans trajets sont complétés d'après lui, avec le signe « ≈ ».
- **Compléter un mois** : bouton **Annuler**, et le formulaire se ferme après l'enregistrement.

## 1.3.3

- Notification de fin de charge, par la commande de votre choix (application mobile, mail, Telegram...), et nouvelle info **Charge terminée** pour les scénarios.
- Le temps restant avant la charge complète s'affiche sur la tuile et le widget Charge, à côté de la vitesse et de l'heure de fin.
- Correction : la sauvegarde d'un widget affichait « Le nom de l'équipement ne peut pas être vide ».
- Page d'un widget : réglages à gauche, aperçu à droite. L'aperçu reste à l'écran pendant que vous cochez, et se réduit pour tenir en entier.
- **Contrôle technique** : saisissez la date du dernier, le plugin calcule la prochaine date limite et vous prévient avant.
- **Compteur de la prise** : choisissez la commande Jeedom qui mesure votre prise ou votre borne, et les kWh des recharges à la maison sont mesurés au lieu d'être estimés.
- **Chercher les recharges passées** : retrouve dans l'historique de ce compteur les recharges à la maison que le plugin n'avait pas vues.

## 1.3.2

- Nouvelles infos **Charge programmée** (oui ou non) et **Départ de la charge** (en clair) : elles indiquent si la prise est branchée et si la charge partira toute seule à l'heure réglée dans le véhicule. Affichées aussi sur la tuile et les widgets.
- Widgets : taille réglable (largeur et hauteur), et cases à cocher pour choisir ce qui s'affiche.

## 1.3.1

- Panneau : **Compléter un mois** permet de saisir les km, les kWh et les coûts d'un mois passé que le plugin n'a pas pu récupérer.
- Nouveau widget **Complet** pour les Designs : presque toutes les infos et commandes du véhicule.
- Chaque commande est expliquée sous son nom, dans l'onglet **Commandes**, et dans la [documentation](commandes.md).
- Le prix du kWh est partout indiqué (TTC).
- Sécurité : Jeedom ne remet les accès Peugeot et Electro-Mob qu'au démon, sur la même machine (réseau privé sous Docker) et avec la clé du plugin. La clé personnelle d'un utilisateur est refusée.
- Sécurité : la clé du plugin ne passe plus dans l'adresse des requêtes, donc plus dans les journaux du serveur web.
- Sécurité : la position exacte du véhicule n'est plus envoyée aux pages par la tuile et les widgets. Celle du domicile n'est lisible qu'avec un droit sur le véhicule.

## 1.3.0

- Tuile : option pour arrêter la charge à la fin des prochaines heures creuses, aussi disponible en commandes pour les scénarios.
- Six widgets à fond transparent pour les Designs, à choisir dans la page du plugin (**Ajouter un widget**).
- Panneau : valeur et unité affichées au-dessus de chaque barre des graphiques.

## 1.2.1

- Correction : aucune recharge n'était relevée sur un compte EVC-net avec une simple carte (Electro-Mob...). Le site refusait la demande du plugin avec une erreur 500. Tout l'historique du compte est maintenant lu.
- Logo et bannière aux couleurs de Jeedom.

## 1.2.0

- Recharges du véhicule comparées à celles de vos services : celles qui n'y figurent pas sont attribuées à la maison, avec votre prix d'électricité.
- Mois d'avant l'installation : énergie et coût à la maison calculés d'après les trajets.
- Bilans par mois et par année, maison et services séparés, et nouvelles informations Jeedom (`month_home_cost`, `year_cost`...).
- Correction : « 500 : Internal Server Error » à l'ouverture et à l'enregistrement des prix. Les plages d'heures creuses ne s'affichaient pas.
- Une recharge facturée par un service n'est plus comptée comme faite à la maison.
- Compte EVC-net : si une carte est refusée par le site, les autres sont quand même lues. Un relevé vide indique ce qui a été trouvé.
- Panneau : le bouton **Dashboard** devient **Accueil**. Il ouvre la page d'accueil de votre profil, ou le Dashboard sur la pièce du véhicule.

## 1.1.1

- Nouvel équipement pour le compte de recharge EVC-net (Electro-Mob...) : recharge en cours, dernière recharge, bilans du mois, de l'année et du total, et commande **Relever les recharges**.
- Infos et commandes regroupées par thème (batterie, charge, climatisation, portes...), avec une colonne **Thème** dans l'onglet Commandes. La mise à jour range une seule fois les commandes existantes ; l'ordre que vous choisissez ensuite est conservé.
- Correction : l'historique des trajets n'était pas enregistré (« Data too long for column 'ext_id' »).
- Partie **Tarifs** refaite : des questions simples, où trouver chaque prix, et un exemple calculé.
- Panneau : boutons pour revenir au plugin ou au Dashboard.
- Nouveau logo.

## 1.1.0

- Panneau **Trajets et recharges** : carte, listes et bilans mensuels, avec le coût aux 100 km.
- Coût des recharges : tarif du domicile avec heures creuses, tarifs par service, correction à la main.
- Relevé des recharges d'un compte EVC-net (Electro-Mob...) et import CSV pour les autres services.
- Nouvelles informations : distance de la maison, à la maison, dernière recharge, distance et coût du mois.
- Photo du véhicule sur la tuile.

## 1.0.0

- Première version : lecture de l'état du véhicule, événements temps réel, commandes à distance, limite de charge, tuile dédiée.
