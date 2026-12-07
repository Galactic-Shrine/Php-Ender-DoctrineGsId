<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\DoctrineGsId\Tests;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\StringType;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\ORM\Tools\SchemaTool;
use GalacticShrine\Ender\Bridge\GsId\GsIdIdentifier;
use GalacticShrine\Ender\DoctrineDbal\ConnectionFactory;
use GalacticShrine\Ender\DoctrineGsId\GsIdBinaryType;
use GalacticShrine\Ender\DoctrineGsId\GsIdType;
use GalacticShrine\Ender\DoctrineGsId\GsIdTypes;
use GalacticShrine\Ender\DoctrineGsId\Tests\Fixtures\Record;
use GalacticShrine\Ender\DoctrineGsId\Tests\Fixtures\BinaryRecord;
use GalacticShrine\Ender\DoctrineOrm\EntityManagerFactory;
use GalacticShrine\GsId\GsId;
use GalacticShrine\GsId\GsIdCase;
use GalacticShrine\GsId\GsIdFormat;
use GalacticShrine\GsId\GsIdOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Fixtures/Record.php';
require_once __DIR__ . '/Fixtures/BinaryRecord.php';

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
        self::assertInstanceOf(GsIdBinaryType::class, $Registry->get(GsIdTypes::DEFAULT));
        self::assertTrue($Registry->has('custom_string'));
        self::assertFalse((new TypeRegistry())->has(GsIdType::NAME));
        $Conflict = new TypeRegistry([GsIdType::NAME => new StringType()]);
        try { GsIdTypes::Register($Conflict); self::fail('Conflicting registration accepted'); }
        catch (\LogicException) { self::assertInstanceOf(StringType::class, $Conflict->get(GsIdType::NAME)); }
        self::assertFalse($Conflict->has(GsIdTypes::DEFAULT));
    }

    public function testBinaryStorageRoundTripsNullBytesAndStreams(): void
    {
        $Type = new GsIdBinaryType();
        $Platform = new MySQLPlatform();
        $Bytes = str_repeat("\0\xFF\x80\x20", 8);
        $Native = GsId::fromBytes($Bytes);
        $Id = new GsIdIdentifier($Native);
        self::assertSame('BINARY(32)', $Type->getSQLDeclaration(['length' => 3], $Platform));
        self::assertSame(ParameterType::BINARY, $Type->getBindingType());
        self::assertNull($Type->convertToDatabaseValue(null, $Platform));
        self::assertNull($Type->convertToPHPValue(null, $Platform));
        foreach ([$Native, $Id, $Id->ToStorageString()] as $Input) {
            self::assertSame($Bytes, $Type->convertToDatabaseValue($Input, $Platform));
        }
        $Stream = fopen('php://temp', 'w+b');
        try {
            fwrite($Stream, $Bytes);
            rewind($Stream);
            self::assertSame($Bytes, $Type->convertToPHPValue($Stream, $Platform)->ToGsId()->toBytes());
        } finally {
            fclose($Stream);
        }
        self::assertSame($Bytes, $Type->convertToPHPValue($Bytes, $Platform)->ToGsId()->toBytes());
        $this->expectException(ConversionException::class);
        $Type->convertToPHPValue($Bytes . "\0", $Platform);
    }

    public static function Mappings(): iterable
    {
        yield 'legacy hexadecimal' => [Record::class, 'ender_gsid_records', GsIdType::NAME];
        yield 'default binary' => [BinaryRecord::class, 'ender_gsid_binary_records', GsIdTypes::DEFAULT];
    }

    #[DataProvider('Mappings')]
    public function testOrmIdentifiersRelationsParametersAndSchemaStability(string $Class, string $Table, string $Type): void
    {
        $Registry = new TypeRegistry();
        GsIdTypes::Register($Registry);
        $Configuration = (new Configuration())->setTypeProvider($Registry);
        $Connection = ConnectionFactory::Create(['driver' => 'pdo_sqlite', 'memory' => true], $Configuration);
        $Manager = EntityManagerFactory::Create($Connection, [__DIR__ . '/Fixtures']);
        $Schema = new SchemaTool($Manager);
        $Metadata = $Manager->getMetadataFactory()->getAllMetadata();
        $Schema->createSchema($Metadata);
        $Parent = new $Class('Parent 🌌'); $Child = new $Class('Child'); $Child->Parent = $Parent;
        $Manager->persist($Parent); $Manager->persist($Child); $Manager->flush();
        $Id = $Child->Id; $Manager->clear();
        $Loaded = $Manager->find($Class, $Id);
        self::assertInstanceOf(GsIdIdentifier::class, $Loaded->Id);
        self::assertSame($Id->ToStorageString(), (string) $Loaded->Id);
        self::assertSame('Parent 🌌', $Loaded->Parent->Label);
        self::assertSame($Loaded, $Manager->find($Class, $Id->ToStorageString()));
        self::assertSame($Loaded, $Manager->createQuery('SELECT r FROM ' . $Class . ' r WHERE r.Id = :id')
            ->setParameter('id', $Id, $Type)->getSingleResult());
        self::assertSame($Type === GsIdTypes::DEFAULT ? $Id->ToGsId()->toBytes() : $Id->ToStorageString(), $Connection->fetchOne(
            'SELECT id FROM ' . $Table . ' WHERE id = ?', [$Id], [$Type]));
        self::assertSame([], $Schema->getUpdateSchemaSql($Metadata));
        $Loaded->Label = 'Updated'; $Manager->flush(); $Manager->clear();
        self::assertSame('Updated', $Manager->find($Class, $Id)->Label);
        $Manager->remove($Manager->find($Class, $Id)); $Manager->flush();
        self::assertNull($Manager->find($Class, $Id));
    }
}
