# Sure Petcare Connect

<img src="plugin_info/surepetconnect_icon.png" alt="Icône du plugin Sure Petcare Connect" width="96">

Plugin [Jeedom](https://www.jeedom.com) pour les appareils connectés [Sure Petcare](https://www.surepetcare.com) reliés à un Hub : chatière Connect, Pet Door Connect et fontaine Felaqua Connect.

**Version 0.1.0** · Jeedom 4.4 ou supérieur · Debian 12 · sans dépendance ni démon

> Projet communautaire, sans lien avec Sure Petcare ou Jeedom. Le plugin utilise l'API cloud de l'application Sure Petcare, qui n'est pas documentée publiquement (comme Home Assistant et surepy) : elle peut changer sans prévenir.

## Appareils

| Appareil | État |
|---|---|
| Chatière Connect (Cat Flap Connect) | Pris en charge |
| Pet Door Connect | Pris en charge, non testé |
| Felaqua Connect | Pris en charge |
| Hub | Connexion seulement |
| Distributeur Connect, Distributeur Lite | Non pris en charge (signalés à la synchronisation) |

## Fonctions

- **Animaux** : à la maison ou dehors, depuis quand, dernière boisson à la Felaqua. Correction de la position si la chatière s'est trompée (passage par une fenêtre...).
- **Chatière** : verrouillage (ouverte, sortie bloquée, entrée bloquée, fermée), couvre-feu et ses horaires, piles, signal. Ordres de verrouillage.
- **Felaqua** : eau restante, dernière gorgée, piles, signal.
- **Hub** : connecté ou non.
- **Widgets** pour PC et mobile, mis à jour en direct. Bloquer l'entrée ou fermer la chatière demande une confirmation dans le widget.
- Lecture toutes les 2 minutes par défaut (1, 2, 5 ou 10), une seule requête pour tous les équipements, plus une pour l'eau si une Felaqua est activée.

## Installation

1. Installer le plugin depuis GitHub (dépôt `shun84/jeedom-plugin-surepetconnect`, branche `main`, ID logique `surepetconnect`), puis l'activer.
2. Dans la configuration du plugin, saisir l'e-mail et le mot de passe du compte Sure Petcare, puis sauvegarder.
3. Dans la page du plugin, cliquer sur **Synchroniser** : un équipement est créé par appareil et par animal.
4. Choisir un objet parent pour chaque équipement.

**Synchroniser** peut être relancé après l'ajout d'un animal ou d'un appareil : les équipements existants ne sont ni renommés ni supprimés.

## Commandes utiles en scénario

| Équipement | Commande | Valeurs |
|---|---|---|
| Animal | Présent | 1 à la maison, 0 dehors |
| Animal | Position | Dedans, Dehors |
| Animal | Mettre dedans / Mettre dehors | Corrige la position dans Sure Petcare |
| Chatière | Verrouillage | Ouverte, Sortie bloquée, Entrée bloquée, Fermée, Couvre-feu |
| Chatière | Mode de verrouillage | 0 à 4, dans le même ordre |
| Chatière | Ouvrir, Bloquer la sortie, Bloquer l'entrée, Fermer | Ordres |

Un ordre de verrouillage est appliqué par le Hub en quelques secondes ; l'état envoyé reste affiché jusqu'à 2 minutes en attendant. Si Sure Petcare ne confirme pas l'ordre, la commande est en erreur et rien n'est renvoyé automatiquement.

## Sécurité

- Le mot de passe et le jeton de connexion sont chiffrés dans la base Jeedom.
- Le plugin se connecte une fois, puis réutilise le jeton. Si les identifiants sont refusés, il ne réessaie pas avant 30 minutes (ou dès qu'ils sont modifiés), pour ne pas faire bloquer le compte.
- **Bloquer l'entrée** et **Fermer** empêchent un animal dehors de rentrer : à utiliser avec prudence dans les scénarios.

## Limites

- Tout passe par le cloud Sure Petcare : sans Internet, ni lecture ni ordre.
- Le niveau des piles est estimé à partir de leur tension (4 piles AA, 1,2 V vide, 1,6 V pleine par pile), comme surepy.
- La Felaqua n'indique l'eau restante qu'à chaque événement (gorgée, remplissage).

## Dépannage

| Problème | Piste |
|---|---|
| « Identifiants Sure Petcare refusés » | Vérifier l'e-mail et le mot de passe dans l'application, puis les ressaisir dans la configuration du plugin |
| « Trop de requêtes » | Choisir une lecture moins fréquente |
| Une chatière ou une Felaqua « hors ligne » | Piles ou portée du Hub |
| Un nouvel animal n'apparaît pas | Relancer **Synchroniser** |

## Sources

Appels de l'API et calcul des piles : d'après [surepy](https://github.com/benleb/surepy) et l'intégration Sure Petcare de Home Assistant.

## Licence

[GNU AGPL v3](LICENSE).
