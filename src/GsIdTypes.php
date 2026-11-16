<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\DoctrineGsId;

use Doctrine\DBAL\Types\TypeRegistry;

/** Register explicitly on the connection's registry before creating its entity manager. */
final class GsIdTypes
{
    public static function Register(TypeRegistry $Registry): void
    {
        if ($Registry->has(GsIdType::NAME)) {
            if (!$Registry->get(GsIdType::NAME) instanceof GsIdType) {
                throw new \LogicException('The ender_gsid type is already registered by another implementation.');
            }
            return;
        }
        $Registry->register(GsIdType::NAME, GsIdType::class);
    }
}
