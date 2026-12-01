<?php

declare(strict_types=1);

namespace kim\present\test\tests;

use kim\present\test\Boomshakalaka;
use PHPUnit\Framework\TestCase;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;

final class UseHandlerTest extends TestCase{
    /** @return array{string, \Closure}|null */
    private function handlerOf(Item $item) : ?array{
        $class = new \ReflectionClass(Boomshakalaka::class);
        $plugin = $class->newInstanceWithoutConstructor();
        return $class->getMethod("getUseHandler")->invoke($plugin, $item);
    }

    public function testTntHasHandler() : void{
        self::assertSame(Boomshakalaka::PERMISSION_TNT, $this->handlerOf(VanillaBlocks::TNT()->asItem())[0] ?? null);
    }

    public function testSpawnEggHasHandler() : void{
        self::assertSame(Boomshakalaka::PERMISSION_SPAWN_EGG, $this->handlerOf(VanillaItems::ZOMBIE_SPAWN_EGG())[0] ?? null);
    }

    public function testDiamondSwordHasHandler() : void{
        self::assertSame(Boomshakalaka::PERMISSION_CLEAR, $this->handlerOf(VanillaItems::DIAMOND_SWORD())[0] ?? null);
    }

    public function testPermissionsAreDeclaredInPluginYml() : void{
        $yml = (string) file_get_contents(__DIR__ . "/../plugin.yml");
        foreach([Boomshakalaka::PERMISSION_TNT, Boomshakalaka::PERMISSION_SPAWN_EGG, Boomshakalaka::PERMISSION_CLEAR] as $permission){
            self::assertStringContainsString("  $permission:\n", $yml);
        }
    }

    public function testOtherItemsHaveNoHandler() : void{
        self::assertNull($this->handlerOf(VanillaItems::IRON_SWORD()));
        self::assertNull($this->handlerOf(VanillaBlocks::DIRT()->asItem()));
        self::assertNull($this->handlerOf(VanillaItems::AIR()));
    }
}
