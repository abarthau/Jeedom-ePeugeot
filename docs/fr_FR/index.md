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

## Commandes

Les informations apparaissent à la première valeur reçue : un véhicule qui n'a pas une donnée n'a pas la commande. Certaines sont masquées par défaut.

| Action | Remarque |
|---|---|
| Rafraîchir | Relit les données connues de Peugeot, sans réveiller le véhicule. |
| Réveiller le véhicule | Demande au véhicule d'envoyer son état. 6 fois par 20 minutes au maximum. |
| Démarrer / Arrêter la charge | L'arrêt passe en charge différée : elle reprendra à l'heure programmée. |
| Programmer la charge | Heure de la charge différée, dans le message : `22:30`. |
| Régler la limite de charge | Jeedom arrête la charge au niveau choisi. 100 % : sans limite. |
| Charge limitée / complète (véhicule) | Limite gérée par le véhicule lui-même, si le modèle la propose. |
| Démarrer / Arrêter la climatisation | Véhicule à l'arrêt, verrouillé, batterie suffisante (environ 20 %) ou en charge. |
| Verrouiller / Déverrouiller, feux, klaxon | Demandent Connect Plus ou Remote Control. Déverrouillage et klaxon demandent confirmation. |

L'info **Dernière commande** suit chaque ordre : envoyée, réveil du véhicule, réussie, ou la raison de l'échec. La réponse peut prendre deux minutes.

La limite de charge dépend des lectures : la charge peut dépasser le niveau choisi de quelques pour cent. Jeedom et le démon doivent rester allumés.

L'info **Position** a le format `latitude,longitude`, utilisable par les plugins de géolocalisation.

## Exemple : réveil régulier

Véhicule arrêté, les données peuvent dater de plusieurs heures. Un scénario peut appeler **Réveiller le véhicule**, une ou deux fois par jour. Des réveils fréquents vident la batterie 12 V.

## Sécurité

- Les jetons Peugeot et le code PIN sont conservés chiffrés dans la base Jeedom. Ils figurent donc dans vos sauvegardes.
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

Le log **epeugeotd**, en niveau Debug, détaille les échanges. Il ne contient ni jeton ni position.
