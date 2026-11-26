<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

// Une combinaison vendable d'un produit, avec son propre prix : une taille, une matière, ou les deux.
#[ORM\Entity]
#[Assert\Expression(
    'this.getSize() or this.getFabric()',
    message: 'Une variante doit avoir au moins une taille ou une matière.',
)]
class ProductVariant
{
    // Une taille écrite dans un texte, avec l'espace qui la précède : « 140x190 », « 140X200 », « 180*200 »
    public const SIZE_IN_TEXT = '\s*(?<!\d)(\d{2,3})\s*[x×X*]\s*(\d{2,3})(?!\d)';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // Supprimer le produit supprime ses variantes : Doctrine s'en charge, et la base aussi si la suppression se fait hors Doctrine
    #[ORM\ManyToOne(inversedBy: 'variants')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Product $product = null;

    // Ex. « 160x200 »
    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30, maxMessage: 'La taille ne peut pas dépasser {{ limit }} caractères.')]
    private ?string $size = null;

    // La matière qui change le prix (ex. céramique sur une table).
    // Les tissus proposés sans effet sur le prix restent dans Product::$fabrics.
    #[ORM\ManyToOne]
    private ?Fabric $fabric = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Assert\NotNull(message: 'Le prix initial est obligatoire.')]
    #[Assert\Positive(message: 'Le prix doit être supérieur à 0.')]
    #[Assert\LessThanOrEqual(value: 50000, message: 'Le prix ne peut pas dépasser {{ compared_value }} €.')]
    private ?string $initialPrice = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Assert\NotNull(message: 'Le prix actuel est obligatoire.')]
    #[Assert\Positive(message: 'Le prix doit être supérieur à 0.')]
    #[Assert\LessThanOrEqual(
        propertyPath: 'initialPrice',
        message: 'Le prix actuel ne peut pas dépasser le prix initial.'
    )]
    private ?string $actualPrice = null;

    #[ORM\Column(options: ['default' => 0])]
    #[Assert\NotNull(message: 'Le stock est obligatoire (0 = sur commande).')]
    #[Assert\PositiveOrZero(message: 'Le stock ne peut pas être négatif.')]
    #[Assert\LessThanOrEqual(value: 9999, message: 'Stock invraisemblable : {{ compared_value }} maximum.')]
    private ?int $stock = 0;

    // Ordre d'affichage sur la fiche
    #[ORM\Column]
    private ?int $position = 1;

    // L'ancienne adresse d'une fiche regroupée dans cette variante, pour sa redirection 301
    #[ORM\Column(length: 180, nullable: true, unique: true)]
    private ?string $legacySlug = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function setProduct(?Product $product): static
    {
        $this->product = $product;

        return $this;
    }

    public function getSize(): ?string
    {
        return $this->size;
    }

    public function setSize(?string $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function getFabric(): ?Fabric
    {
        return $this->fabric;
    }

    public function setFabric(?Fabric $fabric): static
    {
        $this->fabric = $fabric;

        return $this;
    }

    public function getInitialPrice(): ?string
    {
        return $this->initialPrice;
    }

    public function setInitialPrice(string $initialPrice): static
    {
        $this->initialPrice = $initialPrice;

        return $this;
    }

    public function getActualPrice(): ?string
    {
        return $this->actualPrice;
    }

    public function setActualPrice(string $actualPrice): static
    {
        $this->actualPrice = $actualPrice;

        return $this;
    }

    public function getStock(): ?int
    {
        return $this->stock;
    }

    public function setStock(int $stock): static
    {
        $this->stock = $stock;

        return $this;
    }

    public function getPosition(): ?int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getLegacySlug(): ?string
    {
        return $this->legacySlug;
    }

    public function setLegacySlug(?string $legacySlug): static
    {
        $this->legacySlug = $legacySlug;

        return $this;
    }

    // Le texte d'une fiche regroupée, qui vend toutes les tailles : la sienne en disparaît (« Lit coffre CLOUDY 160x200 » devient
    // « Lit coffre CLOUDY »). Collée au mot suivant (« 160x200à cadre »), elle laisse une espace à sa place.
    public static function withoutSize(?string $text): ?string
    {
        return $text === null ? null : preg_replace(['/' . self::SIZE_IN_TEXT . '(?=\p{L})/u', '/' . self::SIZE_IN_TEXT . '/u'], [' ', ''], $text);
    }

    // Sa taille est un nom de composition (« Ensemble 3+2+1 », « Fauteuil ») et non une mesure (« 160x200 », « Ø 45 »)
    public function isComposition(): bool
    {
        return $this->size !== null && !preg_match('/^[\dØ]/u', $this->size);
    }

    // Son libellé sur un devis : « Taille 160x200, matière Céramique (Premium) », ou « Ensemble 3+2+1 »
    public function getLabel(): string
    {
        return ucfirst(implode(', ', array_filter([
            $this->size ? ($this->isComposition() ? '' : 'taille ') . $this->size : null,
            $this->fabric ? 'matière ' . $this->fabric : null,
        ])));
    }

    // Ce qui distingue deux variantes d'un même produit : sa taille et sa matière (contrainte Unique de Product::$variants)
    public static function combination(self $variant): string
    {
        // L'objet et non l'id : une matière créée dans le même envoi n'a pas encore d'id
        return mb_strtolower((string) $variant->size) . '|' . ($variant->fabric ? spl_object_id($variant->fabric) : '');
    }
}
