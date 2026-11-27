<?php

namespace App\Tests\Unit;

use App\Menu\MenuItem;
use PHPUnit\Framework\TestCase;

class MenuItemTest extends TestCase
{
    public function testChildrenAreOrderedByPriorityStably(): void
    {
        $root = new MenuItem('root', '');
        $root->addChild(new MenuItem('c', 'C', 30));
        $root->addChild(new MenuItem('a1', 'A1', 10));
        $root->addChild(new MenuItem('a2', 'A2', 10));
        $root->addChild(new MenuItem('b', 'B', 20));

        self::assertSame(['a1', 'a2', 'b', 'c'], array_map(fn (MenuItem $i) => $i->getId(), $root->getChildren()));
    }

    public function testGroupItemsAreNotTranslated(): void
    {
        $item = (new MenuItem('g', '<b>Group</b>'))->setTranslate(false)->setRoute('grase_users', ['group' => 'x']);
        self::assertFalse($item->isTranslate());
        self::assertSame(['group' => 'x'], $item->getRouteParams());
    }
}
