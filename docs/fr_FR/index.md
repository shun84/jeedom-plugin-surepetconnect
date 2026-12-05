# Sure Petcare Connect

Chatière Connect, Pet Door Connect, Felaqua Connect et Hub Sure Petcare, via le cloud de l'application.

1. Dans la configuration du plugin, saisir l'e-mail et le mot de passe du compte Sure Petcare, puis sauvegarder.
2. Dans la page du plugin, cliquer sur **Synchroniser** : un équipement par appareil et par animal.
3. Choisir un objet parent pour chaque équipement.

Lecture toutes les 2 minutes par défaut (réglable : 1, 2, 5 ou 10 minutes).

## Animaux

**Présent** vaut 1 à la maison et 0 dehors, **Depuis** donne l'heure du dernier passage. **Mettre dedans** et **Mettre dehors** corrigent la position si la chatière s'est trompée. **Dernière boisson** vient de la Felaqua.

## Chatière

**Verrouillage** : Ouverte, Sortie bloquée, Entrée bloquée, Fermée ou Couvre-feu. Les ordres **Ouvrir**, **Bloquer la sortie**, **Bloquer l'entrée** et **Fermer** sont appliqués par le Hub en quelques secondes. Un ordre non confirmé par Sure Petcare met la commande en erreur ; il n'est jamais renvoyé automatiquement.

**Bloquer l'entrée** et **Fermer** empêchent un animal dehors de rentrer : le widget demande une confirmation.

## Felaqua

**Eau restante** et **Dernière gorgée** sont mises à jour à chaque événement de la fontaine (gorgée, remplissage).

## Compte

Le mot de passe et le jeton sont chiffrés dans Jeedom. Si les identifiants sont refusés, le plugin ne réessaie pas avant 30 minutes, ou dès qu'ils sont modifiés.
