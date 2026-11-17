<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\DoctrineGsId;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\Type;
use GalacticShrine\Ender\Bridge\GsId\GsIdIdentifier;
use GalacticShrine\GsId\GsId;

/** Ender identifiers stored as 64 lowercase hexadecimal characters. */
final class GsIdType extends Type
{
    public const NAME = 'ender_gsid';

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getStringTypeDeclarationSQL(['length' => 64, 'fixed' => true]);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return $this->convertToPHPValue($value, $platform)?->ToStorageString();
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?GsIdIdentifier
    {
        if ($value === null || $value instanceof GsIdIdentifier) {
            return $value;
        }
        if ($value instanceof GsId) {
            return new GsIdIdentifier($value);
        }
        if (!is_string($value)) {
            throw InvalidType::new($value, self::NAME, ['null', 'string', GsId::class, GsIdIdentifier::class]);
        }
        try {
            return new GsIdIdentifier(GsId::fromString($value));
        } catch (\GalacticShrine\GsId\GsIdException $Error) {
            throw ValueNotConvertible::new($value, self::NAME, 'Expected a valid GsId identifier.', $Error);
        }
    }
}
