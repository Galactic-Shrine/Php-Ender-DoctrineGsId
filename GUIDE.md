# Ender Doctrine GsId — alpha.18

Package optionnel **ender/doctrine-gsid**, dans son propre projet. PHP 8.4.1+, DBAL 4.6+, ender/identity-gsid. Ajouter **ender/doctrine-orm** pour la persistance ORM.

## Configuration explicite

    use Doctrine\DBAL\Configuration;
    use Doctrine\DBAL\Types\TypeRegistry;
    use GalacticShrine\Ender\DoctrineGsId\GsIdTypes;
    use Doctrine\DBAL\DriverManager;

    $Types = new TypeRegistry();
    GsIdTypes::Register($Types);
    $Config = (new Configuration())->setTypeProvider($Types);
    $Connection = DriverManager::getConnection(
        ['driver' => 'pdo_sqlite', 'memory' => true], $Config,
    );

Enregistrer les types avant la création de la connexion et de l’EntityManager. L’exemple utilise un registre local à la connexion. Les réglages globaux de GsId restent indépendants. Une seconde inscription est idempotente. Une collision sur l’un des noms provoque une exception et laisse le registre intact.

## Mapping ORM

    use Doctrine\ORM\Mapping as ORM;
    use GalacticShrine\Ender\Bridge\GsId\GsIdIdentifier;
    use GalacticShrine\Ender\DoctrineGsId\GsIdTypes;

    #[ORM\Id]
    #[ORM\Column(name: 'id', type: GsIdTypes::DEFAULT)]
    public GsIdIdentifier $Id;

Attribuer l'identifiant avant persist, par exemple avec **GsIdFactory::Generate()**. Ne pas mettre GeneratedValue : le pont ne fournit pas de générateur ORM automatique. Les identifiants et relations utilisent GsIdIdentifier, dont la représentation texte reste stable pour la carte d'identité ORM.

| Mapping | Type DBAL | Stockage MySQL |
|---|---|---|
| `GsIdTypes::DEFAULT` ou `GsIdBinaryType::NAME` | `ender_gsid_binary` | `BINARY(32)`, avec liaison binaire |
| `GsIdType::NAME` | `ender_gsid` | `CHAR(64)`, hexadécimal minuscule |

Utiliser le mapping binaire pour les nouvelles applications Galactic-Shrine. Conserver `GsIdType::NAME` pour les colonnes existantes en `CHAR(64)`. Un changement de type dans un schéma existant requiert une migration explicite des clés primaires et étrangères.

Les deux types acceptent `null`, un `GsIdIdentifier`, un `GsId` natif ou une chaîne GsId valide en écriture. Ils restituent `GsIdIdentifier` ou `null` à l’hydratation et lèvent les exceptions de conversion Doctrine pour les entrées invalides. Le type binaire lit les 32 octets natifs sous forme de chaîne ou de flux fourni par le pilote. Pour les paramètres DBAL ou DQL, indiquer le type utilisé par la colonne.

Les tests couvrent SQLite et MySQL : clé primaire, relation, relecture, paramètres typés, modification, suppression et absence de différence de schéma après création. [Démo exécutable](https://github.com/Galactic-Shrine/Php-Ender-DemoMySQL).
