# Ender Doctrine GsId — alpha.14

Package optionnel **ender/doctrine-gsid**, dans son propre projet. PHP 8.4+, DBAL 4.6+, ender/identity-gsid. Ajouter **ender/doctrine-orm** pour la persistance ORM.

## Configuration explicite

    use Doctrine\DBAL\Configuration;
    use Doctrine\DBAL\Types\TypeRegistry;
    use GalacticShrine\Ender\DoctrineGsId\GsIdTypes;
    use GalacticShrine\Ender\DoctrineDbal\ConnectionFactory;

    $Types = new TypeRegistry();
    GsIdTypes::Register($Types);
    $Config = (new Configuration())->setTypeProvider($Types);
    $Connection = ConnectionFactory::Create(
        ['driver' => 'pdo_sqlite', 'memory' => true], $Config,
    );

Enregistrer les types avant la création de la connexion et de l'EntityManager. Le registre appartient à la connexion : aucun enregistrement global, aucune modification des options globales GsId. Les autres types du registre sont conservés. Une seconde inscription est idempotente ; un autre type déjà nommé **ender_gsid** provoque une exception sans remplacement.

## Mapping ORM

    use Doctrine\ORM\Mapping as ORM;
    use GalacticShrine\Ender\Bridge\GsId\GsIdIdentifier;
    use GalacticShrine\Ender\DoctrineGsId\GsIdType;

    #[ORM\Id]
    #[ORM\Column(name: 'id', type: GsIdType::NAME)]
    public GsIdIdentifier $Id;

Attribuer l'identifiant avant persist, par exemple avec **GsIdFactory::Generate()**. Ne pas mettre GeneratedValue : le pont ne fournit pas de générateur ORM automatique. Les identifiants et relations utilisent GsIdIdentifier, dont la représentation texte reste stable pour la carte d'identité ORM.

Le type accepte null, GsIdIdentifier, le GsId natif ou une chaîne GsId valide. Il restitue GsIdIdentifier ou null ; les entrées invalides lèvent une ConversionException Doctrine. La base conserve exactement **64 caractères hexadécimaux minuscules**, via CHAR(64), indépendamment des formats d'affichage GsId. Les requêtes DQL/DBAL avec paramètres GsId doivent préciser **GsIdType::NAME** ; DBAL n'infère pas automatiquement ce type depuis l'objet.

Le nom **gsid** de la bibliothèque tierce reste indépendant. Ce pont utilise **ender_gsid** et les exceptions DBAL 4.6. Aucune modification du code vendor, aucun remplacement d'une ancienne colonne, aucune conversion automatique de données existantes.

Les tests couvrent SQLite et MySQL : clé primaire, relation, relecture, paramètres typés, modification, suppression et absence de différence de schéma après création. [Démo exécutable](../Php-Ender-Examples/doctrine-gsid/README.md).
