<?php

namespace App\Menu;

/**
 * Minimal navigation menu item (replaces the unmaintained appaydin/pd-menu bundle).
 */
final class MenuItem
{
    /** @var MenuItem[] */
    private array $children = [];
    private ?string $route = null;
    private array $routeParams = [];
    private ?string $link = null;
    private ?string $icon = null;
    private bool $translate = true;
    private bool $header = false;
    private bool $collapsible = false;
    private int $priority;
    private ?string $role = null;

    public function __construct(private readonly string $id, private string $label, int $priority = 50)
    {
        $this->priority = $priority;
    }

    public function addChild(MenuItem $child): MenuItem
    {
        $this->children[] = $child;

        return $child;
    }

    /** Role needed to see this item (null: anyone logged in) */
    public function setRole(?string $role): self
    {
        $this->role = $role;

        return $this;
    }

    public function getRole(): ?string
    {
        return $this->role;
    }

    /**
     * Keep only the children (at every level) for which $keep returns true
     *
     * @param callable(MenuItem): bool $keep
     */
    public function filterChildren(callable $keep): void
    {
        $this->children = array_values(array_filter($this->children, $keep));
        foreach ($this->children as $child) {
            $child->filterChildren($keep);
        }
    }

    /** Remove section headers that no longer have any item under them */
    public function removeEmptyHeaders(): void
    {
        $sorted = $this->getChildren();
        $keep = [];
        foreach ($sorted as $i => $child) {
            if ($child->isHeader()) {
                $next = $sorted[$i + 1] ?? null;
                if (null === $next || $next->isHeader()) {
                    continue;
                }
            }
            $keep[] = $child;
        }
        $this->children = $keep;
    }

    /** @return MenuItem[] children ordered by priority (stable) */
    public function getChildren(): array
    {
        $children = $this->children;
        usort($children, static fn (MenuItem $a, MenuItem $b) => $a->priority <=> $b->priority);

        return $children;
    }

    public function setRoute(string $route, array $params = []): self
    {
        $this->route = $route;
        $this->routeParams = $params;

        return $this;
    }

    public function setLink(string $link): self
    {
        $this->link = $link;

        return $this;
    }

    public function setIcon(string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function setTranslate(bool $translate): self
    {
        $this->translate = $translate;

        return $this;
    }

    public function setHeader(bool $header = true): self
    {
        $this->header = $header;

        return $this;
    }

    public function setCollapsible(bool $collapsible = true): self
    {
        $this->collapsible = $collapsible;

        return $this;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getRoute(): ?string
    {
        return $this->route;
    }

    public function getRouteParams(): array
    {
        return $this->routeParams;
    }

    public function getLink(): ?string
    {
        return $this->link;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function isTranslate(): bool
    {
        return $this->translate;
    }

    public function isHeader(): bool
    {
        return $this->header;
    }

    public function isCollapsible(): bool
    {
        return $this->collapsible;
    }
}
