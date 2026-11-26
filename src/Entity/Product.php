<?php

namespace App\Entity;

use App\Enum\ProductModular;
use App\Enum\ProductSide;
use App\Repository\ProductRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Persistence\Event\LifecycleEventArgs;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\HasLifecycleCallbacks]   // dit à Doctrine : "cette entité a des callbacks, va les chercher"
#[UniqueEntity('slug', message: 'Cette adresse est déjà utilisée par un autre produit.')]
class Product
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 160, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.')]
    private ?string $name = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\Regex(
        pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
        message: "L'adresse ne doit contenir que des minuscules, des chiffres et des tirets — ni accents, ni espaces, ni majuscules."
    )]
    private ?string $slug = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $dimension = null;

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

    #[ORM\Column]
    #[Assert\NotNull(message: 'Le stock est obligatoire (0 = sur commande).')]
    #[Assert\PositiveOrZero(message: 'Le stock ne peut pas être négatif.')]
    #[Assert\LessThanOrEqual(value: 9999, message: 'Stock invraisemblable : {{ compared_value }} maximum.')]
    private ?int $stock = null;

    #[ORM\Column]
    private ?bool $isCustomMade = null;

    #[ORM\Column(enumType: ProductModular::class)]
    private ?ProductModular $isModular = null;

    #[ORM\Column(enumType: ProductSide::class)]
    private ?ProductSide $sideLr = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive(message: 'Le délai doit être un nombre de semaines positif.')]
    #[Assert\LessThanOrEqual(value: 104, message: 'Deux ans maximum ({{ compared_value }} semaines).')]
    private ?int $leadMinWeeks = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive(message: 'Le délai doit être un nombre de semaines positif.')]
    #[Assert\LessThanOrEqual(value: 104, message: 'Deux ans maximum ({{ compared_value }} semaines).')]
    #[Assert\GreaterThanOrEqual(
        propertyPath: 'leadMinWeeks',
        message: 'Le délai maxi doit être supérieur ou égal au délai mini.'
    )]
    private ?int $leadMaxWeeks = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Length(max: 70, maxMessage: 'Google coupe vers 60 caractères. Maximum {{ limit }}.')]
    private ?string $metaTitle = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 165, maxMessage: 'Google coupe vers 160 caractères. Maximum {{ limit }}.')]
    private ?string $metaDescription = null;

    #[ORM\Column]
    #[Assert\Positive(message: "L'ordre d'affichage doit être un nombre positif.")]
    private ?int $position = null;

    #[ORM\Column]
    private ?bool $isActive = null;

    #[ORM\ManyToOne(inversedBy: 'products')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Category $category = null;

    #[ORM\ManyToOne(inversedBy: 'products')]
    private ?Family $family = null;

    /**
     * @var Collection<int, SubCategory>
     */
    #[ORM\ManyToMany(targetEntity: SubCategory::class, inversedBy: 'products')]
    private Collection $subCategories;

    /**
     * @var Collection<int, Fabric>
     */
    #[ORM\ManyToMany(targetEntity: Fabric::class, inversedBy: 'products')]
    private Collection $fabrics;

    /**
     * @var Collection<int, Color>
     */
    #[ORM\ManyToMany(targetEntity: Color::class, inversedBy: 'products')]
    private Collection $colors;

    /**
     * @var Collection<int, self>
     */
    #[ORM\ManyToMany(targetEntity: self::class)]
    private Collection $modules;

    /**
     * @var Collection<int, Media>
     */
    #[ORM\OneToMany(targetEntity: Media::class, mappedBy: 'product', orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    private Collection $media;

    /**
     * Valid : chaque variante passe aussi ses propres contraintes (prix, stock, taille ou matière).
     * Unique : pas deux variantes avec la même taille et la même matière.
     *
     * @var Collection<int, ProductVariant>
     */
    // EAGER : les variantes d'une liste de produits arrivent en une seule requête, pas une par carte
    #[ORM\OneToMany(targetEntity: ProductVariant::class, mappedBy: 'product', cascade: ['persist'], orphanRemoval: true, fetch: 'EAGER')]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    #[Assert\Valid]
    #[Assert\Unique(
        message: 'Une autre variante a déjà cette taille et cette matière.',
        normalizer: [ProductVariant::class, 'combination'],
        errorPath: 'size',
        stopOnFirstError: false,
    )]
    private Collection $variants;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->subCategories = new ArrayCollection();
        $this->fabrics = new ArrayCollection();
        $this->colors = new ArrayCollection();
        $this->modules = new ArrayCollection();
        $this->media = new ArrayCollection();
        $this->variants = new ArrayCollection();
    }


    
    // Appelée automatiquement par Doctrine juste avant le premier INSERT.
    #[ORM\PrePersist]
    public function initTimestamps(): void
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    // Appelée automatiquement par Doctrine juste avant chaque UPDATE.
    #[ORM\PreUpdate]
    public function refreshUpdatedAt(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    // Génère le slug depuis le nom UNIQUEMENT s'il est vide.
    // Rempli à la main → on respecte la saisie (comportement de WordPress ou Shopify), UniqueEntity refuse un doublon.
    // Vidé dans le formulaire → il se régénère depuis le nom, suivi de -2, -3… si l'adresse est déjà prise.
    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function generateSlug(LifecycleEventArgs $args): void
    {
        if ($this->slug === null || trim($this->slug) === '') {
            $base = self::slugFrom($this->name ?? '');
            $this->slug = $args->getObjectManager()->getRepository(self::class)->uniqueSlug($base, $this->id);
        }
    }

    // L'adresse tirée d'un nom : partagée avec l'import de catalogue, qui reconnaît par elle un produit déjà importé
    public static function slugFrom(string $name): string
    {
        return (string) (new AsciiSlugger())->slug($name)->lower();
    }

    // Prix et stock deviennent le résumé des variantes : prix de la moins chère (et son prix barré), somme des stocks.
    // Des compositions ne se comparent pas (un fauteuil seul n'est pas « à partir de » pour un ensemble 3+2+1) :
    // le prix est alors celui de la première, sur laquelle la fiche s'ouvre.
    // PreFlush et non PreUpdate : appelé à chaque flush, même si seules les variantes (modifiées depuis leur produit) ont changé.
    #[ORM\PreFlush]
    public function refreshFromVariants(): void
    {
        $variants = $this->variants->toArray();

        if ($variants === []) {
            return;
        }

        usort($variants, static fn (ProductVariant $a, ProductVariant $b) => (float) $a->getActualPrice() <=> (float) $b->getActualPrice());
        $shown = $this->hasCompositions() ? $this->variants->first() : $variants[0];

        $this->actualPrice = $shown->getActualPrice();
        $this->initialPrice = $shown->getInitialPrice();
        $this->stock = array_sum(array_map(static fn (ProductVariant $variant) => $variant->getStock(), $variants));
    }

    // Ses variantes sont des compositions (« Ensemble 3+2+1 », « Fauteuil »), pas les tailles d'un même meuble : la première en décide
    public function hasCompositions(): bool
    {
        return ($first = $this->variants->first()) && $first->isComposition();
    }

    // La fiche publique propose un même choix pour toutes les variantes : une taille pour toutes ou pour aucune, idem pour la matière.
    #[Assert\Callback]
    public function validateVariantCriteria(ExecutionContextInterface $context): void
    {
        foreach (['getSize' => 'une taille', 'getFabric' => 'une matière'] as $getter => $criterion) {
            $filled = $this->variants->filter(static fn (ProductVariant $variant) => $variant->$getter() !== null)->count();

            if ($filled !== 0 && $filled !== $this->variants->count()) {
                $context->buildViolation("Toutes les variantes doivent avoir {$criterion}, ou aucune.")
                    ->atPath('variants')
                    ->addViolation();
            }
        }
    }


    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getDimension(): ?string
    {
        return $this->dimension;
    }

    public function setDimension(?string $dimension): static
    {
        $this->dimension = $dimension;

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

    public function isCustomMade(): ?bool
    {
        return $this->isCustomMade;
    }

    public function setIsCustomMade(bool $isCustomMade): static
    {
        $this->isCustomMade = $isCustomMade;

        return $this;
    }

    public function getIsModular(): ?ProductModular
    {
        return $this->isModular;
    }

    public function setIsModular(ProductModular $isModular): static
    {
        $this->isModular = $isModular;

        return $this;
    }

    public function getSideLr(): ?ProductSide
    {
        return $this->sideLr;
    }

    public function setSideLr(ProductSide $sideLr): static
    {
        $this->sideLr = $sideLr;

        return $this;
    }

    public function getLeadMinWeeks(): ?int
    {
        return $this->leadMinWeeks;
    }

    public function setLeadMinWeeks(?int $leadMinWeeks): static
    {
        $this->leadMinWeeks = $leadMinWeeks;

        return $this;
    }

    public function getLeadMaxWeeks(): ?int
    {
        return $this->leadMaxWeeks;
    }

    public function setLeadMaxWeeks(?int $leadMaxWeeks): static
    {
        $this->leadMaxWeeks = $leadMaxWeeks;

        return $this;
    }

    public function getMetaTitle(): ?string
    {
        return $this->metaTitle;
    }

    public function setMetaTitle(?string $metaTitle): static
    {
        $this->metaTitle = $metaTitle;

        return $this;
    }

    public function getMetaDescription(): ?string
    {
        return $this->metaDescription;
    }

    public function setMetaDescription(?string $metaDescription): static
    {
        $this->metaDescription = $metaDescription;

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

    public function isActive(): ?bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getFamily(): ?Family
    {
        return $this->family;
    }

    public function setFamily(?Family $family): static
    {
        $this->family = $family;

        return $this;
    }

    /**
     * @return Collection<int, SubCategory>
     */
    public function getSubCategories(): Collection
    {
        return $this->subCategories;
    }

    public function addSubCategory(SubCategory $subCategory): static
    {
        if (!$this->subCategories->contains($subCategory)) {
            $this->subCategories->add($subCategory);
        }

        return $this;
    }

    public function removeSubCategory(SubCategory $subCategory): static
    {
        $this->subCategories->removeElement($subCategory);

        return $this;
    }

    /**
     * @return Collection<int, Fabric>
     */
    public function getFabrics(): Collection
    {
        return $this->fabrics;
    }

    public function addFabric(Fabric $fabric): static
    {
        if (!$this->fabrics->contains($fabric)) {
            $this->fabrics->add($fabric);
        }

        return $this;
    }

    public function removeFabric(Fabric $fabric): static
    {
        $this->fabrics->removeElement($fabric);

        return $this;
    }

    /**
     * @return Collection<int, Color>
     */
    public function getColors(): Collection
    {
        return $this->colors;
    }

    public function addColor(Color $color): static
    {
        if (!$this->colors->contains($color)) {
            $this->colors->add($color);
        }

        return $this;
    }

    public function removeColor(Color $color): static
    {
        $this->colors->removeElement($color);

        return $this;
    }

    /**
     * @return Collection<int, self>
     */
    public function getModules(): Collection
    {
        return $this->modules;
    }

    public function addModule(self $module): static
    {
        if (!$this->modules->contains($module)) {
            $this->modules->add($module);
        }

        return $this;
    }

    public function removeModule(self $module): static
    {
        $this->modules->removeElement($module);

        return $this;
    }

    /**
     * @return Collection<int, Media>
     */
    public function getMedia(): Collection
    {
        return $this->media;
    }

    public function addMedium(Media $medium): static
    {
        if (!$this->media->contains($medium)) {
            $this->media->add($medium);
            $medium->setProduct($this);
        }

        return $this;
    }

    public function removeMedium(Media $medium): static
    {
        if ($this->media->removeElement($medium)) {
            // set the owning side to null (unless already changed)
            if ($medium->getProduct() === $this) {
                $medium->setProduct(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, ProductVariant>
     */
    public function getVariants(): Collection
    {
        return $this->variants;
    }

    public function addVariant(ProductVariant $variant): static
    {
        if (!$this->variants->contains($variant)) {
            $this->variants->add($variant);
            $variant->setProduct($this);
        }

        return $this;
    }

    public function removeVariant(ProductVariant $variant): static
    {
        if ($this->variants->removeElement($variant)) {
            // on annule le lien seulement s'il pointait bien vers ce produit
            if ($variant->getProduct() === $this) {
                $variant->setProduct(null);
            }
        }

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    
    // La photo qui représente le produit partout ailleurs que dans sa galerie : vignette du catalogue, de l'accueil, et image de partage. C'est la première, donc c'est le glisser-déposer de la fiche produit qui la décide.
    public function getMainMedia(): ?Media
    {
        return $this->getPhotos()[0] ?? null;
    }

    // Celle qui apparaît au survol de la carte : la deuxième de la galerie.
    public function getHoverMedia(): ?Media
    {
        return $this->getPhotos()[1] ?? null;
    }

    /**
     * Les photos seules, dans l'ordre de la galerie. Les vidéos en sont exclues :
     * une vidéo glissée en tête ne doit pas devenir la vignette du catalogue.
     *
     * @return list<Media>
     */
    public function getPhotos(): array
    {
        return array_values(
            $this->media->filter(static fn (Media $media) => $media->isPhoto())->toArray(),
        );
    }

    /**
     * Les tissus et coloris proposés, les finitions des matières de ses variantes et ses autres finitions,
     * tels qu'on les écrit sur un devis : « Chenille Monica, Terra Cota - 1012 ». Suggérés à la saisie d'une ligne.
     * Une finition de matière garde sa matière (« Céramique (Premium) ») : seules celles de la variante choisie sont proposées.
     *
     * @return list<array{material: ?string, label: string}>
     */
    public function getFinishes(): array
    {
        $finishes = $this->colors->map(static fn (Color $color) => ['material' => null, 'label' => $color->getName()])->toArray();
        $fabrics = [...array_map(static fn (Fabric $fabric) => [null, $fabric], $this->fabrics->toArray()),
            ...array_map(static fn (Fabric $fabric) => [(string) $fabric, $fabric], array_filter($this->variants->map(static fn (ProductVariant $variant) => $variant->getFabric())->toArray()))];
        foreach ($fabrics as [$material, $fabric]) {
            foreach ($fabric->getFabricColors() as $fabricColor) {
                $finishes[] = ['material' => $material, 'label' => trim($fabric->getName() . ' ' . $fabric->getReference()) . ', ' . $fabricColor->getName()];
            }
        }

        return array_values(array_unique($finishes, \SORT_REGULAR));
    }

    // Représentation texte de l'entité — utilisée dans les listes de choix
    // (le champ « Modules » d'un ensemble modulable, notamment).
    public function __toString(): string
    {
        return $this->name ?? '';
    }

}
