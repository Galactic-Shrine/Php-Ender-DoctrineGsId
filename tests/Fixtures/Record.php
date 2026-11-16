<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\DoctrineGsId\Tests\Fixtures;

use Doctrine\ORM\Mapping as ORM;
use GalacticShrine\Ender\Bridge\GsId\GsIdIdentifier;
use GalacticShrine\Ender\DoctrineGsId\GsIdType;
use GalacticShrine\GsId\GsId;

#[ORM\Entity]
#[ORM\Table(name: 'ender_gsid_records')]
class Record
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: GsIdType::NAME)]
    public GsIdIdentifier $Id;

    #[ORM\Column(length: 100)]
    public string $Label;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'parent_id', referencedColumnName: 'id', nullable: true)]
    public ?self $Parent = null;

    public function __construct(string $Label)
    {
        $this->Id = new GsIdIdentifier(GsId::newGsId());
        $this->Label = $Label;
    }
}
