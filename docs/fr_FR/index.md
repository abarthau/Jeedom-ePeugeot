# Plugin e-Peugeot

Ce plugin relie Jeedom à votre véhicule électrique Peugeot, avec votre compte MyPeugeot.

## Mise en route

Dans la page de configuration du plugin, installez les dépendances, puis démarrez le démon.

### 1. Connecter le compte Peugeot

Peugeot renvoie le code de connexion vers son application mobile, pas vers un site. Il faut donc le copier à la main, une seule fois. Faites-le sur un ordinateur, avec Chrome ou Edge.

1. Choisissez votre pays, puis cliquez sur **Ouvrir la page de connexion Peugeot**.
2. Dans cette page, appuyez sur **F12**, ouvrez l'onglet **Réseau** (*Network*) et cochez **Conserver le journal** (*Preserve log*). Sans cette case, l'adresse est effacée à chaque changement de page.
3. Connectez-vous, puis validez l'autorisation si elle est demandée. La page change une ou plusieurs fois, puis s'arrête.
4. Dans le filtre de l'onglet **Réseau**, tapez `oauth2redirect`. Copiez en entier l'adresse qui commence par `mymap://oauth2redirect`. Si rien n'apparaît, videz le filtre, cliquez sur la dernière ligne `authorize` et cherchez `Location` dans ses en-têtes de réponse.
5. Collez-la dans **Adresse ou code obtenu**, puis cliquez sur **Valider** sans attendre : le code expire vite.

Le véhicule est créé automatiquement. Votre mot de passe Peugeot n'est jamais transmis à Jeedom.

### 2. Activer les commandes à distance (facultatif)

Les commandes doivent déjà fonctionner dans l'application MyPeugeot, avec un code PIN à 4 chiffres.

1. Cliquez sur **Recevoir le SMS**.
2. Saisissez le code reçu et votre code PIN, puis cliquez sur **Activer**.

Trop de codes PIN erronés bloquent le compte. Le nombre d'appareils associés et de SMS est aussi limité par Peugeot : ne répétez pas cette étape sans raison.

### 3. Réglages

| Réglage | Effet |
|---|---|
| Intervalle de lecture | 300 s par défaut. En charge, en route ou en climatisation, la lecture passe à 120 s au plus. |
| Réveil pendant la charge | Demande des valeurs fraîches au véhicule toutes les 15 min pendant la charge. 0 pour désactiver. |
| Rayon du domicile | 200 m par défaut autour de la position de Jeedom (**Réglages → Système → Configuration → Informations**). Une recharge dans ce rayon prend le tarif du domicile. |
| Pertes en charge lente | 10 % par défaut : le compteur délivre plus que ce que la batterie reçoit. |
| Enregistrer les positions | Nécessaire au tracé des trajets. |
| Conserver l'historique | En mois. Vide : toujours. |

## Trajets et recharges

Le panneau affiche la carte des trajets, la liste des trajets et des recharges, et les bilans par mois et par année. Ouvrez-le depuis la page du plugin (**Trajets et recharges**) ou en cliquant sur la photo de la tuile. Pour l'avoir aussi dans le menu **Accueil**, cochez **Afficher le panneau desktop** dans la configuration du plugin.

![Le panneau en action : bilans, trajets et recharges](../images/panel.gif)

Choisissez la **période** en haut : 30 jours au départ. Votre choix est retenu dans ce navigateur pour la prochaine visite.

- **Tout** : depuis les premières données connues.
- **Dates au choix** : pour compter depuis un jour précis, remplissez la première date et videz la seconde. La période ira toujours jusqu'à aujourd'hui.
- Si la période commence avant les données, le panneau indique la date du premier trajet et de la première recharge connus. Quand ces deux dates sont éloignées, le **coût pour 100 km** n'est pas fiable : choisissez une période où les deux sont connus.

Les cinq cases résument la période :

| Case | Ce qu'elle indique |
|---|---|
| Distance parcourue | Kilomètres de tous les trajets de la période. |
| Consommation moyenne | Énergie prise dans la batterie en roulant, pour 100 km. |
| Énergie rechargée | kWh pris à la maison et dans les services de recharge, pertes comprises. |
| Coût des recharges | Prix de ces kWh, à la maison et dans les services. |
| Coût pour 100 km | Coût des recharges divisé par la distance. Sur une période courte, il varie beaucoup : une recharge peut servir à des trajets d'une autre période. |

Quatre onglets donnent ensuite le détail : **Bilans** (graphiques et tableau, sur la durée de votre choix), **Trajets** (carte et liste ; cliquez sur un trajet pour ne voir que lui), **Recharges** (lieu, énergie et coût, à corriger si besoin) et **Véhicule** (état actuel de la voiture).

![L'onglet Bilans](../images/balance.png)

![L'onglet Trajets, avec la carte](../images/panel.png)

L'onglet **Véhicule** montre les dernières valeurs connues : charge, batterie, portes, conduite, coûts et entretien. La période choisie en haut de la page ne les change pas. Elles sont relues chaque minute tant que l'onglet est ouvert. Une information que votre voiture n'envoie pas n'est pas affichée.

![L'onglet Véhicule](../images/vehicle.png)

Dans la liste des trajets :

- **Batterie** et **Autonomie** : valeurs au départ et à l'arrivée. Peugeot ne les donne pas par trajet : elles viennent de l'historique de Jeedom, et arrivent quelques minutes après le trajet. Un tiret « – » signifie que l'historique manque, ou qu'il ne correspond pas à l'énergie du trajet. Gardez l'historique des commandes **Batterie** et **Autonomie** activé.
- **Prix moyen** : énergie du trajet, pertes de charge comprises, multipliée par le prix moyen du kWh que vous avez rechargé ce mois-là (TTC). Si vous avez rechargé moins d'une batterie pleine dans le mois, les mois d'avant complètent. C'est un calcul, d'où le « ≈ ». Le prix des trajets du mois en cours peut donc encore bouger un peu.

![L'onglet Recharges](../images/charges.png)

- **Trajets** : le plugin demande à Peugeot jusqu'à un an d'historique. Si Peugeot n'en fournit pas, les trajets sont déduits du kilométrage, à partir de l'installation de la version 1.1.
- **Tracé** : il relie le départ, l'arrivée et les positions relevées entre les deux par des lignes droites. Il ne suit donc pas exactement les routes.
- **Fond de carte** : il vient d'OpenStreetMap. Votre navigateur lui demande les images de la zone affichée, ce qui lui révèle cette zone. Aucune autre donnée ne lui est envoyée.
- **Autonomie** : dans la liste des recharges, elle est donnée par la voiture, au début et à la fin. Pour les recharges d'avant la version 1.3.6, elle vient de l'historique de Jeedom, à quelques kilomètres près. Un tiret indique qu'elle n'est pas connue.
- **Recharges** : elles sont repérées à partir de l'état du véhicule. Peugeot ne fournit pas la liste des recharges passées : celles d'avant l'installation viennent de votre service de recharge, et celles de la maison sont calculées par mois (voir ci-dessous).

### Sur téléphone

![Le panneau sur téléphone](../images/mobile.png)

Le panneau s'ouvre aussi dans la version mobile de Jeedom et dans l'application Jeedom :

- en touchant la photo de la voiture sur la tuile ;
- par le menu de Jeedom mobile, dans la liste des plugins ;
- dans l'application, en l'ajoutant à votre menu : choisissez le panneau **e-Peugeot**. S'il n'apparaît pas, fermez puis rouvrez l'application.

La case **Afficher le panneau mobile**, dans la configuration du plugin, doit être cochée. Elle l'est au départ. Tout est disponible, sauf l'import de fichiers, réservé à l'ordinateur.

### Maison ou service de recharge

À chaque relevé du compte de recharge, ou après l'ajout d'un fichier CSV, le plugin compare les recharges :

| Recharge vue par le véhicule | Attribution |
|---|---|
| Présente aussi dans le service | Service, avec l'énergie et le prix facturés. |
| Absente du service | Maison, avec votre prix d'électricité. |
| Absente du service, véhicule garé ailleurs | **À préciser** : choisissez le service dans le panneau. |

Un service choisi à la main dans le panneau n'est jamais changé.

### Importer un fichier

Peugeot ne donne au plugin qu'une partie des anciens trajets. Un fichier CSV peut compléter l'historique.

1. En bas du panneau, ouvrez **Importer des trajets ou des recharges**, puis choisissez le fichier.
2. Le plugin affiche ce qu'il a lu : période, nombre de trajets, kilomètres, et ce qui est déjà connu.
3. Cliquez sur **Ajouter à l'historique**. Ce qui est déjà connu n'est jamais changé ni doublé.

| Fichier | Colonnes nécessaires | Colonnes utiles |
|---|---|---|
| Trajets, dont l'export de l'application Peugeot | Date de départ, distance | Arrivée ou durée, énergie (kWh), adresses, latitude et longitude, kilométrage au compteur |
| Recharges notées par niveau de batterie | Date de début, batterie début (%), batterie fin (%) | Date de fin, énergie (kWh), coût, lieu |
| Recharges d'un service | Date, énergie (kWh) | Date de fin, coût, lieu |

L'ordre des colonnes est libre, en français ou en anglais. La date et l'heure peuvent être dans deux colonnes. Exemple de tableau à faire vous-même :

```
Date de départ;Date d'arrivée;Distance (km);Énergie (kWh)
21/04/2024 17:19;21/04/2024 17:29;7;1,4
```

Si le fichier donne le kilométrage au compteur, le plugin calcule aussi les kilomètres des trajets manquants :

- ils sont répartis également sur les jours sans trajet connu, et signalés par « ≈ » dans l'onglet **Bilans** ;
- avec un compte de recharge relevé, l'énergie prise à la maison est estimée pour ces kilomètres, d'après votre consommation moyenne ;
- une distance saisie dans **Compléter ou corriger un mois** remplace l'estimation de ce mois ;
- l'estimation diminue quand les vrais trajets sont ajoutés ;
- avec la période **Tout**, le total est égal au compteur de la voiture, affiché sous la distance. Si le premier relevé connu dépasse 1 000 km, les kilomètres d'avant sont indiqués à part.

**Retirer ce qui vient d'un fichier** efface les trajets et les recharges par niveau de batterie importés. Les recharges d'un service restent : retirez-les une par une dans la liste.

### Compléter un mois

![Compléter un mois](../images/month-entry.png)

Dans l'onglet **Bilans**, sous le tableau, un administrateur peut ouvrir **Compléter ou corriger un mois** et saisir ce que le plugin n'a pas pu récupérer, jusqu'à dix ans en arrière. Le crayon d'une ligne ouvre directement le bon mois.

- Une valeur saisie remplace celle du mois. Une case vide garde la valeur calculée, affichée en gris.
- Un crayon signale chaque valeur saisie. **Revenir aux valeurs calculées** les efface toutes pour ce mois.
- Si vous donnez les kWh sans le coût, il est calculé avec vos tarifs de ce mois-là.
- Seuls les mois terminés sont modifiables. Les bilans de l'année et les graphiques sont mis à jour.
- Ces valeurs sont conservées même si vous limitez la durée de l'historique.

### Mois d'avant l'installation

Le plugin calcule un total par mois, signalé par « ≈ » : énergie consommée par les trajets, moins énergie délivrée par les services. Ce calcul ne voit pas la climatisation à l'arrêt ni une recharge payée par un autre moyen. Il utilise le prix valable ce mois-là, et la part d'heures creuses des recharges déjà vues à la maison ; tant qu'il n'y en a aucune, le prix des heures pleines. Il demande que Peugeot fournisse l'historique des trajets et que le compte de recharge ait été relevé.

### Graphiques

Dans l'onglet **Bilans**, les boutons au-dessus des graphiques règlent leur durée et celle du tableau :

- **12 derniers mois**, ou une **année** précise, de janvier à décembre ;
- **Tous les mois**, depuis les premières données ;
- **Comparer les années**, avec une barre par année.

Les deux derniers apparaissent quand il y a des données sur au moins deux années. Votre choix est retenu dans ce navigateur. Chaque barre indique sa valeur ; au-delà de 30 barres, passez la souris dessus pour la lire.

![Les six graphiques des bilans](../images/charts.png)

Sous la distance et le coût, le panneau montre aussi :

- **Consommation** : en kWh aux 100 km, avec la température moyenne du mois sous chaque barre, pour voir l'effet du froid. C'est la température mesurée par la voiture. Elle est relevée à partir de la version 1.3.5, ou plus tôt si vous aviez coché **Historiser** sur **Température extérieure** ;
- **Économies par rapport au carburant** : ce que les mêmes kilomètres auraient coûté avec une autre voiture, moins le coût de vos recharges. Une barre sous la ligne veut dire que l'électricité a coûté plus cher. Les mois d'avant le premier coût de recharge connu ne comptent pas ;
- **Recharges connues à la maison** : la part en heures creuses et en heures pleines, et ce que vous auriez économisé en chargeant tout en heures creuses. La charge est supposée régulière du début à la fin. Ce graphique apparaît si vos heures creuses sont renseignées ;
- **Santé de la batterie** : sa courbe depuis le premier relevé, si votre voiture donne cette valeur.

Pour les économies, ouvrez la configuration du plugin, partie **5. Comparer avec une voiture à carburant** : indiquez la consommation de l'autre voiture, puis choisissez le prix du litre.

- **Prix moyen en France, mois par mois** : gazole, SP95-E10 ou SP95. Chaque mois est calculé avec son propre prix, publié par l'Insee pour la France métropolitaine. La publication a lieu vers le milieu du mois suivant : en attendant, le dernier prix connu est utilisé, puis le mois est corrigé une fois. Passez la souris sur une barre pour voir le prix du litre. Jeedom ne demande que ces prix à l'Insee et ne lui envoie aucune donnée sur vous.
- **Mes propres prix** : pour un autre carburant, ou le prix de votre station. Quand il change, cliquez sur **Le prix a changé** et donnez la date : les économies d'avant ne bougent pas.

![Comparer avec une voiture à carburant](../images/fuel.png)

### Coût des recharges

| Mention | Signification |
|---|---|
| facturé | Prix donné par le service de recharge. |
| estimé | Énergie multipliée par votre tarif. « ≈ » signale une énergie calculée depuis la batterie. |
| mesuré | Énergie lue sur le compteur de la prise, multipliée par votre tarif. |
| saisi | Prix corrigé à la main. Il n'est plus modifié. Videz la case pour revenir à l'estimation. |

Le plugin ne connaît aucun prix. Dans la configuration, partie **Combien coûtent vos recharges ?**, remplissez seulement ce qui vous concerne :

| Où vous rechargez | Quoi saisir | Où le trouver |
|---|---|---|
| À la maison | Prix du kWh (TTC), et heures creuses si vous en avez | Facture d'électricité |
| Carte Electro-Mob, compte connecté | Rien | Le prix est lu sur le site |
| Autres bornes | Prix du réseau (TTC), le plus souvent au kWh | Application du réseau |

![Les prix à la maison, avec heures creuses](../images/prices.png)

Cliquez ensuite sur **Enregistrer mes prix** : le bouton **Sauvegarder** de Jeedom ne les enregistre pas.

### Quand un prix change

Chaque recharge garde le prix valable le jour où elle a eu lieu. Dans la même partie de la configuration :

- **Mes prix changent** : donnez la date de début, puis les nouveaux prix. Les recharges d'avant ne bougent pas.
- Pour ajouter d'anciens prix, choisissez aussi **Mes prix changent**, avec une date de début passée. Ils s'arrêtent au début de la période suivante.
- **Corriger les prix...** : choisissez une période pour réparer une erreur de saisie. Seuls ses coûts estimés sont recalculés.

Un prix facturé par le service ou un coût saisi à la main n'est jamais recalculé.

L'énergie estimée dépend de la **capacité utile** de la batterie. Si la valeur annoncée par Peugeot est absente ou fausse, saisissez-la dans la page de l'équipement.

### Mesurer les recharges à la maison avec un compteur

Sans compteur, l'énergie prise à la maison est estimée d'après la batterie et un pourcentage de pertes. Si une prise connectée ou un compteur mesure la prise de la voiture dans Jeedom, le plugin peut utiliser sa valeur réelle.

![Réglage du compteur de la prise](../images/meter.png)

1. Ouvrez votre véhicule dans la page du plugin.
2. Dans **Compteur de la prise**, choisissez l'info du compteur. Préférez l'**énergie en kWh ou Wh** ; la puissance (W) convient aussi. L'intensité (A) n'est qu'approximative : le plugin suppose 230 V en monophasé.
3. Sauvegardez, puis cliquez sur **Vérifier**.

Le compteur doit mesurer **seulement la voiture**. Une valeur incohérente avec la batterie est ignorée : la recharge reste alors estimée, et le journal du plugin le signale. Le compteur est relevé chaque minute, et il est ignoré pour les recharges faites ailleurs.

**Retrouver les recharges passées**

Si la commande du compteur est historisée, cliquez sur **Voir les recharges du compteur**. Le plugin lit jusqu'à trois ans d'historique, et son propre relevé des 40 derniers jours. Il montre tout ce que le compteur a vu : à ajouter, déjà dans la liste, ou ignoré avec la raison. Rien n'est ajouté avant votre accord.

Peugeot ne signale pas toujours les charges courtes. Cochez **Ajouter seul les recharges que Peugeot n'a pas signalées** pour que le plugin les ajoute chaque heure. Une charge compte à partir de 0,5 kWh, 30 minutes après sa fin.

- Les recharges déjà connues ne sont pas ajoutées une deuxième fois. Celles qui étaient estimées reçoivent la mesure du compteur.
- Les mois couverts par le compteur n'utilisent plus l'estimation tirée des trajets.
- Jeedom réduit l'historique ancien, souvent à une valeur par heure : les horaires sont alors exacts à une heure près.
- Un compteur relevé une seule fois par jour ne permet pas de retrouver les recharges.
- Les coûts sont calculés avec vos tarifs du jour de la recharge.

### Compte de recharge EVC-net (Electro-Mob, 50five...)

Si le site de votre carte se termine par `evc-net.com`, le plugin peut relever vos recharges une fois par heure. Dans la configuration, saisissez l'adresse du site, l'identifiant et le mot de passe, puis cliquez sur **Connecter**. Si le site envoie un code par e-mail, saisissez-le dans la case qui apparaît.

- Chaque recharge relevée complète celle que le véhicule a signalée au même moment. Sans correspondance, elle est ajoutée.
- EVC-net n'a pas d'API publique : le plugin lit le site comme un navigateur. Une évolution du site peut interrompre la lecture.
- Quand la session d'un compte protégé par un code expire, Jeedom affiche un message et attend que vous vous reconnectiez.

#### L'équipement du compte

Au premier relevé réussi, le plugin crée un équipement au nom du service, par exemple **Electro-Mob**. Ses informations viennent du site de la carte, pas du véhicule :

| Thème | Informations |
|---|---|
| Recharge en cours | En cours ou non, début, durée, énergie, lieu. |
| Dernière recharge | Date, durée, énergie, coût, prix du kWh (TTC), lieu. Ce prix reste vide si le site ne donne qu'un prix hors taxe. |
| Bilans | Nombre, énergie et coût : ce mois, mois dernier, cette année, total. |
| Liaison | Compte connecté, dernier relevé, et la commande **Relever les recharges**. |

Le relevé a lieu une fois par heure, et toutes les 10 minutes pendant une recharge. Une recharge commencée entre deux relevés n'est donc pas vue tout de suite : un scénario peut appeler **Relever les recharges**. Les coûts ne comptent que les recharges dont le site donne le prix.

Si vous supprimez cet équipement, il ne revient qu'en reconnectant le compte. L'historique des recharges du véhicule n'est pas touché.

### Autres services

Exportez vos recharges en CSV depuis le site du service, puis [importez le fichier](#importer-un-fichier) dans le panneau. Il doit contenir au moins une colonne de date et une colonne d'énergie en kWh.

## Commandes

**[À quoi sert chaque commande](commandes.md)** : l'explication de toutes les infos et actions. Le même texte est dans le plugin, sous le nom de chaque commande : ouvrez votre véhicule, puis l'onglet **Commandes**. Les commandes y sont réparties en onglets par thème (batterie, charge, climatisation, etc.) ; **Toutes** affiche la liste entière.

![Les commandes réparties en onglets](../images/commands.png)

Les informations apparaissent à la première valeur reçue : un véhicule qui n'a pas une donnée n'a pas la commande. Certaines sont masquées par défaut.

Infos et actions sont regroupées par thème. Vous pouvez changer leur ordre en les faisant glisser, puis en sauvegardant : une nouvelle commande se place à la suite de son thème sans toucher au reste.

| Action | Remarque |
|---|---|
| Rafraîchir | Relit les données connues de Peugeot, sans réveiller le véhicule. |
| Réveiller le véhicule | Demande au véhicule d'envoyer son état. 6 fois par 20 minutes au maximum. |
| Démarrer / Arrêter la charge | L'arrêt passe en charge différée : elle reprendra à l'heure programmée. |
| Programmer la charge | Heure de la charge différée, dans le message : `22:30`. |
| Régler la limite de charge | Jeedom arrête la charge au niveau choisi. 100 % : sans limite. |
| Arrêter la charge en fin d'heures creuses / Annuler | Voir ci-dessous. |
| Charge limitée / complète (véhicule) | Limite gérée par le véhicule lui-même, si le modèle la propose. |
| Démarrer / Arrêter la climatisation | Véhicule à l'arrêt, verrouillé, batterie suffisante (environ 20 %) ou en charge. |
| Verrouiller / Déverrouiller, feux, klaxon | Demandent Connect Plus ou Remote Control. Déverrouillage et klaxon demandent confirmation. |

![La tuile](../images/tile.png)

Quand la voiture roule, la tuile est entourée de bleu et affiche un bandeau **En route**. À l'arrêt avec le contact, le bandeau indique **Contact mis**. Les réglages de charge reviennent une fois le contact coupé.

![La tuile quand la voiture roule](../images/driving.png)

Peugeot n'envoie pas la conduite en direct : la vitesse est celle du dernier relevé, dont l'heure est indiquée. Le bandeau peut donc apparaître ou disparaître avec quelques minutes de retard.

L'info **Dernière commande** suit chaque ordre : envoyée, réveil du véhicule, réussie, ou la raison de l'échec. La réponse peut prendre deux minutes.

La limite de charge dépend des lectures : la charge peut dépasser le niveau choisi de quelques pour cent. Jeedom et le démon doivent rester allumés.

### Widgets pour les Designs

![Six des widgets en action](../images/widgets.gif)

1. Dans la page du plugin, cliquez sur **Ajouter un widget**. Ses réglages s'ouvrent.
2. Choisissez le **widget à afficher** : jauge batterie, charge, climatisation, coût du mois, silhouette, bandeau compact, complet ou bilans. L'aperçu se met à jour aussitôt.
3. Pour la silhouette, le bandeau et le widget complet, choisissez l'**image de la voiture** : les photos fournies par Peugeot, sous plusieurs angles, ou le dessin du plugin. Si une seule photo est proposée, cliquez une fois sur **Synchroniser** dans la page du plugin.
4. Choisissez la couleur du texte selon le fond de votre Design.
5. Si besoin, réglez la **taille** et décochez ce que vous ne voulez pas voir (voir ci-dessous), puis sauvegardez.
6. Dans votre Design, passez en mode édition, puis clic droit > **Ajouter équipement**, et choisissez le widget. Il est dans le même objet que le véhicule.

![Choix du widget](../images/widget-choice.gif)

Le widget **Complet** réunit presque toutes les infos et commandes. Il n'affiche que ce que votre véhicule fournit, et jamais la position exacte. Pour ajouter le klaxon ou l'heure de charge différée, masqués au départ, cochez **Afficher** sur cette commande dans l'onglet **Commandes** du véhicule.

![Le widget complet](../images/widget-full.png)

Chaque symbole est accompagné de son nom. Pour un widget plus court, décochez **Mots à côté des symboles** : le nom s'affiche alors en passant la souris, ou en appuyant sur l'info sur un écran tactile. Un symbole **barré** veut dire non : prise non branchée, climatisation arrêtée, contact coupé, alarme inactive, aucune alerte. Une info en **orange** demande votre attention.

Le widget **Bilans** reprend les chiffres du panneau : coût des recharges, coût aux 100 km, distance, énergie rechargée, consommation et économies par rapport au carburant, avec quatre graphiques des 12 derniers mois.

![Le widget Bilans](../images/widget-report.png)

- Les boutons **Ce mois**, **Mois dernier**, l'année en cours et **12 mois** changent les chiffres, pas les graphiques. Votre choix est retenu sur chaque appareil.
- Le signe **≈** indique qu'une partie est estimée.
- Un mois de moins de 100 km n'a pas de barre dans **Coût aux 100 km** : une seule recharge fausserait le résultat.
- Pour n'afficher qu'un graphique, décochez tout le reste dans les réglages.

Ajoutez autant de widgets que vous voulez : un Design n'affiche qu'une fois un même équipement, chaque widget est donc un équipement à part. Il n'apparaît pas sur le Dashboard, sauf si vous cochez **Visible**.

**Taille et contenu**

Les réglages sont à gauche et l'aperçu à droite (au-dessus sur un petit écran). L'aperçu change à chaque réglage et reste visible quand la liste défile. Un grand widget y est réduit pour tenir en entier ; sa taille réelle ne change pas.

![Taille et contenu d'un widget](../images/widget-settings.png)

- **Taille** : largeur et hauteur en pixels. La taille saisie s'applique partout, et la souris ne la change plus dans le Design. Laissez une case vide pour une taille automatique, modifiable dans le Design. La jauge et la voiture s'adaptent à la place disponible ; pour les autres modèles, une hauteur trop petite ajoute un défilement.
- **À afficher** : décochez ce que vous ne voulez pas voir. Un bouton décoché est vraiment retiré de la page, utile pour **Déverrouiller** sur une tablette partagée.

## Programmer le préconditionnement

La page du véhicule a un onglet **Préconditionnement**. Il montre les quatre programmes de climatisation enregistrés dans la voiture.

![Programmes de climatisation](../images/climate.png)

1. Réglez l'heure où vous montez dans la voiture, puis les jours. **Actif** met le programme en service.
2. Cliquez sur **Envoyer au véhicule**. La réponse peut prendre deux minutes si la voiture est en veille.
3. Attendez le message **La voiture a accepté les programmes**. Sans lui, rien n'a changé dans la voiture.

Il faut avoir activé les commandes à distance. Les quatre programmes partent ensemble et remplacent ceux de la voiture ; une climatisation en marche n'est pas arrêtée. Si vous venez de changer un programme dans l'application Peugeot, cliquez d'abord sur **Relire les programmes**.

D'après la notice du Rifter, la climatisation démarre environ 45 minutes avant l'heure si la voiture est branchée, 20 minutes sinon, et continue 10 minutes après. La voiture doit être verrouillée, contact coupé. Débranchée, il lui faut plus de 50 % de batterie. Après deux préconditionnements sans reprendre la voiture débranchée, elle désactive le programme.

### Savoir si la charge partira toute seule

L'info **Charge programmée** passe à 1 quand les trois conditions sont réunies : la prise est branchée, la voiture est en attente, et une heure est réglée au tableau de bord. **Départ de la charge** dit la même chose en clair, par exemple « Programmée à 22:30 ».

- L'heure seule ne suffit pas : Peugeot la donne même quand la prise est débranchée.
- « Branchée, départ non confirmé » : le câble est branché, mais la voiture n'annonce pas qu'elle attend son heure. Vérifiez au tableau de bord, ou utilisez **Réveiller le véhicule** pour relire son état.
- Après une charge arrêtée par la borne, la voiture peut aussi se dire en attente : Peugeot ne distingue pas les deux cas.
- Exemple de scénario : à 22 h, si **À la maison** vaut 1 et **Charge programmée** vaut 0, envoyez-vous une notification.

### Suivre la charge et être prévenu de la fin

Pendant la charge, la tuile et les widgets **Charge** et **Complet** affichent la vitesse, le temps restant et l'heure de fin. La vitesse est en km/h : c'est le nombre de kilomètres d'autonomie gagnés par heure. Le temps restant est estimé par la voiture pour une charge à 100 %, sans tenir compte de la limite choisie dans Jeedom.

Pour recevoir un message à la fin :

1. Ouvrez votre véhicule dans la page du plugin.
2. Dans **Envoyer les notifications par**, choisissez la commande qui envoie le message : application mobile Jeedom, mail, Telegram...
3. Sauvegardez, puis cliquez sur **Essayer**.

Le message part quand la voiture annonce la fin, ou quand la limite de charge choisie est atteinte, avec quelques minutes de retard au plus en temps normal. Rien n'est envoyé si vous débranchez avant la fin, ni pour un simple complément de moins de 3 %. Pour une action plus complète, utilisez l'info **Charge terminée** comme déclencheur d'un scénario.

### Être prévenu avant le contrôle technique

Dans la page du véhicule, remplissez **Dernier contrôle technique**. Si le véhicule n'en a pas encore passé, remplissez plutôt **Première mise en circulation** (case B de la carte grise).

- Le plugin compte 4 ans après la mise en circulation pour le premier contrôle, puis 2 ans entre deux contrôles : c'est la règle française pour une voiture particulière. L'intervalle se change, par exemple pour un autre pays.
- Un message part 30 jours avant la date limite (délai réglable), une semaine avant, puis si la date est dépassée. Il est envoyé à partir de 9 h par la commande choisie dans **Envoyer les notifications par**, ou à défaut dans le centre de messages de Jeedom.
- Après chaque contrôle, mettez la date à jour. En cas de contre-visite ou de validité réduite, fiez-vous à la date inscrite sur le procès-verbal.
- Les infos **Prochain contrôle technique** et **Contrôle technique dans (jours)** peuvent servir dans un scénario, et la date s'affiche sur le widget **Complet**.

### Arrêter la charge à la fin des heures creuses

Cochez l'option sur la tuile : elle affiche la date et l'heure de l'arrêt. Il faut avoir saisi vos heures creuses dans la configuration et activé les commandes à distance.

![L'option sur la tuile](../images/tile.gif)

- L'arrêt a lieu à la fin des heures creuses en cours, ou des prochaines. Avec deux plages par jour, c'est la première qui se termine.
- L'option sert **une seule fois**, puis se décoche. Pour l'avoir chaque soir, appelez **Arrêter la charge en fin d'heures creuses** dans un scénario.
- Si le véhicule ne répond pas, l'ordre est répété pendant 15 minutes. L'info **Dernière commande** indique le résultat.
- L'arrêt passe en charge différée : si le véhicule reste branché, il reprendra à l'heure de charge différée réglée dans le véhicule.
- Si vous changez vos heures creuses, décochez puis recochez l'option.

L'info **Position** a le format `latitude,longitude`, utilisable par les plugins de géolocalisation.

## Exemple : réveil régulier

Véhicule arrêté, les données peuvent dater de plusieurs heures. Un scénario peut appeler **Réveiller le véhicule**, une ou deux fois par jour. Des réveils fréquents vident la batterie 12 V.

## Sécurité

- Les jetons Peugeot et le code PIN sont conservés chiffrés dans la base Jeedom. Ils figurent donc dans vos sauvegardes.
- Seul le démon, avec la clé API du plugin, peut lire ces accès : un message « refusé » dans le log **epeugeot** signale une autre tentative.
- L'historique des positions et le mot de passe du compte de recharge (chiffré) sont aussi dans la base Jeedom et ses sauvegardes.
- Toute personne qui a accès à l'équipement voit ses trajets dans le panneau.
- Toute personne qui peut exécuter les commandes de l'équipement peut **déverrouiller le véhicule**. Limitez les droits dans Jeedom, ou désactivez la commande en la masquant dans la tuile et en réservant l'équipement aux administrateurs.
- Évitez d'utiliser **Déverrouiller** dans un scénario : la confirmation n'y est pas demandée.

## Dépannage

| Message | Solution |
|---|---|
| Code ou session refusé par Peugeot | Le code a expiré ou a déjà servi. Recommencez la connexion. |
| La connexion au compte Peugeot a expiré | Refaites l'étape 1. L'étape 2 reste valable avec le même compte. |
| Nombre maximal d'appareils associés (`MAXNBTOOLS`) | Réinitialisez le code PIN dans MyPeugeot, puis refaites l'étape 2. |
| Compte bloqué (`NOK_BLOCKED`) | Trop de codes PIN erronés : réinitialisez-le dans MyPeugeot. |
| Service non compris dans l'abonnement | La commande demande un service absent de votre contrat. |
| Le véhicule n'a pas répondu | Véhicule hors réseau ou en veille profonde. Peugeot coupe la connexion sans trajet de plus de 15 minutes depuis 7 jours. |
| Données anciennes ou position absente | Vérifiez que le mode privé du véhicule n'est pas activé. |
| Identifiant ou mot de passe refusé par le portail | Vérifiez-les sur le site de la carte, puis recliquez sur **Connecter**. Le plugin ne réessaie pas seul, pour ne pas bloquer le compte. |
| Aucune recharge terminée trouvée | Videz la case du numéro de carte, puis cliquez sur **Relever**. Si rien ne change, la ligne « aucune recharge terminée » du log **epeugeotd** décrit ce que le site contient, sans donnée personnelle. En attendant, utilisez l'import CSV. |
| Recharge sans coût | Renseignez le prix dans la configuration, ou saisissez le coût dans le panneau. Vérifiez aussi le service choisi, et la capacité utile si l'énergie manque aussi. |

Le log **epeugeotd**, en niveau Debug, détaille les échanges. Il ne contient ni jeton ni position.
