<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\DoctrineGsId\Tests;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\StringType;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\ORM\Tools\SchemaTool;
use GalacticShrine\Ender\Bridge\GsId\GsIdIdentifier;
use GalacticShrine\Ender\DoctrineDbal\ConnectionFactory;
use GalacticShrine\Ender\DoctrineGsId\GsIdType;
use GalacticShrine\Ender\DoctrineGsId\GsIdTypes;
use GalacticShrine\Ender\DoctrineGsId\Tests\Fixtures\Record;
use GalacticShrine\Ender\DoctrineOrm\EntityManagerFactory;
use GalacticShrine\GsId\GsId;
use GalacticShrine\GsId\GsIdCase;
use GalacticShrine\GsId\GsIdFormat;
use GalacticShrine\GsId\GsIdOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Fixtures/Record.php';

final class GsIdTypeTest extends TestCase
{
    public function testCanonicalConversionsAreIndependentOfGlobalFormatting(): void
    {
        $Type = new GsIdType();
        $Platform = new SQLitePlatform();
        $Native = GsId::newGsId();
        $Id = new GsIdIdentifier($Native);
        $Options = [GsIdOptions::getDefaultCase(), GsIdOptions::getDefaultTextFormat(), GsIdOptions::getDefaultDatabaseFormat()];
        foreach ([$Native, $Id, $Native->toString(GsIdFormat::D, GsIdCase::Upper),
            $Native->toString(GsIdFormat::N, GsIdCase::Upper)] as $Input) {
            $Stored = $Type->convertToDatabaseValue($Input, $Platform);
            self::assertSame($Id->ToStorageString(), $Stored);
            self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $Stored);
            self::assertTrue($Native->equals($Type->convertToPHPValue($Stored, $Platform)->ToGsId()));
        }
        self::assertSame($Id, $Type->convertToPHPValue($Id, $Platform));
        self::assertNull($Type->convertToDatabaseValue(null, $Platform));
        self::assertNull($Type->convertToPHPValue(null, $Platform));
        self::assertSame($Options, [GsIdOptions::getDefaultCase(), GsIdOptions::getDefaultTextFormat(), GsIdOptions::getDefaultDatabaseFormat()]);
        self::assertSame('CHAR(64)', $Type->getSQLDeclaration(['length' => 3], new MySQLPlatform()));
    }

    public static function InvalidValues(): iterable
    {
        foreach (['', 'invalid', str_repeat('g', 64), str_repeat('a', 63), 42, false, [], new \stdClass()] as $Value) {
            yield [$Value];
        }
    }

    #[DataProvider('InvalidValues')]
    public function testInvalidValuesThrowDoctrineConversionExceptions(mixed $Value): void
    {
        $this->expectException(ConversionException::class);
        (new GsIdType())->convertToDatabaseValue($Value, new SQLitePlatform());
    }

    public function testRegistrationIsLocalIdempotentAndDoesNotOverrideTypes(): void
    {
        $Registry = new TypeRegistry(['custom_string' => new StringType()]);
        GsIdTypes::Register($Registry);
        $Type = $Registry->get(GsIdType::NAME);
        GsIdTypes::Register($Registry);
        self::assertSame($Type, $Registry->get(GsIdType::NAME));
        self::assertTrue($Registry->has('custom_string'));
        self::assertFalse((new TypeRegistry())->has(GsIdType::NAME));
        $Conflict = new TypeRegistry([GsIdType::NAME => new StringType()]);
        try { GsIdTypes::Register($Conflict); self::fail('Conflicting registration accepted'); }
        catch (\LogicException) { self::assertInstanceOf(StringType::class, $Conflict->get(GsIdType::NAME)); }
    }

    public function testOrmIdentifiersRelationsParametersAndSchemaStability(): void
    {
        $Registry = new TypeRegistry();
        GsIdTypes::Register($Registry);
        $Configuration = (new Configuration())->setTypeProvider($Registry);
        $Connection = ConnectionFactory::Create(['driver' => 'pdo_sqlite', 'memory' => true], $Configuration);
        $Manager = EntityManagerFactory::Create($Connection, [__DIR__ . '/Fixtures']);
        $Schema = new SchemaTool($Manager);
        $Metadata = $Manager->getMetadataFactory()->getAllMetadata();
        $Schema->createSchema($Metadata);
        $Parent = new Record('Parent 🌌'); $Child = new Record('Child'); $Child->Parent = $Parent;
        $Manager->persist($Parent); $Manager->persist($Child); $Manager->flush();
        $Id = $Child->Id; $Manager->clear();
        $Loaded = $Manager->find(Record::class, $Id);
        self::assertInstanceOf(GsIdIdentifier::class, $Loaded->Id);
        self::assertSame($Id->ToStorageString(), (string) $Loaded->Id);
        self::assertSame('Parent 🌌', $Loaded->Parent->Label);
        self::assertSame($Loaded, $Manager->find(Record::class, $Id->ToStorageString()));
        self::assertSame($Loaded, $Manager->createQuery('SELECT r FROM ' . Record::class . ' r WHERE r.Id = :id')
            ->setParameter('id', $Id, GsIdType::NAME)->getSingleResult());
        self::assertSame($Id->ToStorageString(), $Connection->fetchOne(
            'SELECT id FROM ender_gsid_records WHERE id = ?', [$Id], [GsIdType::NAME]));
        self::assertSame([], $Schema->getUpdateSchemaSql($Metadata));
        $Loaded->Label = 'Updated'; $Manager->flush(); $Manager->clear();
        self::assertSame('Updated', $Manager->find(Record::class, $Id)->Label);
        $Manager->remove($Manager->find(Record::class, $Id)); $Manager->flush();
        self::assertNull($Manager->find(Record::class, $Id));
    }
}
