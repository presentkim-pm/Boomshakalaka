<?php

/**
 *  ____                           _   _  ___
 * |  _ \ _ __ ___  ___  ___ _ __ | |_| |/ (_)_ __ ___
 * | |_) | '__/ _ \/ __|/ _ \ '_ \| __| ' /| | '_ ` _ \
 * |  __/| | |  __/\__ \  __/ | | | |_| . \| | | | | | |
 * |_|   |_|  \___||___/\___|_| |_|\__|_|\_\_|_| |_| |_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/PresentKim
 * @license https://www.gnu.org/licenses/lgpl-3.0 LGPL-3.0 License
 *
 *   (\ /)
 *  ( . .) ♥
 *  c(")(")
 *
 * @noinspection PhpDocSignatureInspection
 * @noinspection SpellCheckingInspection
 * @noinspection PhpUnusedParameterInspection
 */

declare(strict_types=1);

namespace kim\present\test;

use Closure;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\TNT;
use pocketmine\entity\Location;
use pocketmine\entity\object\PrimedTNT;
use kim\present\libmultilingual\traits\MultilingualPluginTrait;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\item\Item;
use pocketmine\item\ItemBlock;
use pocketmine\item\ItemTypeIds;
use pocketmine\item\ItemUseResult;
use pocketmine\item\SpawnEgg;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\world\sound\ClickSound;

use function count;
use function is_dir;
use function rmdir;
use function scandir;

final class Boomshakalaka extends PluginBase implements Listener{
    use MultilingualPluginTrait;

    public const PERMISSION_TNT = "boomshakalaka.tnt";
    public const PERMISSION_SPAWN_EGG = "boomshakalaka.spawnegg";
    public const PERMISSION_CLEAR = "boomshakalaka.clear";

    /** Ticks a player must wait between two uses, so holding the use button does not repeat it every few ticks */
    public const COOLDOWN_TICKS = 20;

    /** @phpstan-var \WeakMap<Player, int> the server tick of each player's last use */
    private \WeakMap $lastUseTicks;

    protected function onEnable() : void{
        $this->lastUseTicks = new \WeakMap();
        $this->getServer()->getPluginManager()->registerEvents($this, $this);

        /**
         * This is a plugin that does not use data folders.
         * Delete the unnecessary data folder of this plugin for users.
         */
        $dataFolder = $this->getDataFolder();
        if(is_dir($dataFolder)){
            $entries = scandir($dataFolder);
            if($entries !== false && count($entries) <= 2){
                @rmdir($dataFolder);
            }
        }
    }

    /**
     * @return array{string, Closure(Player, Item) : int, string}|null the permission, the handler (returns how many
     *                                                                  entities it affected) and the result message
     *                                                                  key of the given item, or null if the item
     *                                                                  does nothing
     */
    private function getUseHandler(Item $item) : ?array{
        return match(true){
            $item instanceof ItemBlock && $item->getBlock() instanceof TNT => [
                self::PERMISSION_TNT,
                $this->useTnt(...),
                "boomshakalaka.result.tnt"
            ],
            $item instanceof SpawnEgg => [
                self::PERMISSION_SPAWN_EGG,
                $this->useSpawnEgg(...),
                "boomshakalaka.result.spawnegg"
            ],
            $item->getTypeId() === ItemTypeIds::DIAMOND_SWORD => [
                self::PERMISSION_CLEAR,
                $this->useDiamondSword(...),
                "boomshakalaka.result.clear"
            ],
            default => null
        };
    }

    /** Spawns a primed TNT on the ground along the player's line of sight, returns how many were spawned */
    private function useTnt(Player $player, Item $_) : int{
        $i = 0;
        foreach($player->getLineOfSight(120) as $block){
            $block = $this->dropToGround($block);
            $fuse = (int) (10 + (++$i / 2));
            $entity = new PrimedTNT(
                Location::fromObject($block->getPosition(), $player->getWorld()),
                CompoundTag::create()->setShort("Fuse", $fuse)
            );
            $entity->spawnToAll();
        }
        return $i;
    }

    /** Uses the spawn egg on the ground along the player's line of sight, returns how many mobs were spawned */
    private function useSpawnEgg(Player $player, Item $item) : int{
        if(!$item instanceof SpawnEgg){
            return 0;
        }

        $spawned = 0;
        foreach($player->getLineOfSight(40) as $block){
            $block = $this->dropToGround($block);

            $returnedItems = [];
            $result = (clone $item)->onInteractBlock(
                $player,
                $block,
                $block,
                Facing::UP,
                new Vector3(0, 0, 0),
                $returnedItems
            );
            if($result === ItemUseResult::SUCCESS){
                ++$spawned;
            }
        }
        return $spawned;
    }

    /** Despawns every entity of the world except the players, returns how many were removed */
    private function useDiamondSword(Player $player, Item $_) : int{
        $removed = 0;
        foreach($player->getWorld()->getEntities() as $entity){
            if(!$entity instanceof Player){
                $entity->flagForDespawn();
                ++$removed;
            }
        }
        return $removed;
    }

    /** Moves down from the given block until the block below it is not air */
    private function dropToGround(Block $block) : Block{
        $minY = $block->getPosition()->getWorld()->getMinY();
        while($block->getPosition()->y > $minY && $block->getSide(Facing::DOWN)->getTypeId() === BlockTypeIds::AIR){
            $block = $block->getSide(Facing::DOWN);
        }
        return $block;
    }

    public function onPlayerItemUse(PlayerItemUseEvent $event) : void{
        $player = $event->getPlayer();
        $item = $player->getInventory()->getItemInHand();
        $use = $this->getUseHandler($item);
        if($use === null){
            return;
        }
        [$permission, $handler, $messageKey] = $use;
        if(!$player->hasPermission($permission)){
            return;
        }

        $event->cancel();
        $currentTick = $this->getServer()->getTick();
        $lastTick = $this->lastUseTicks[$player] ?? null;
        if($lastTick !== null && $currentTick - $lastTick < self::COOLDOWN_TICKS){
            return;
        }
        $this->lastUseTicks[$player] = $currentTick;
        $count = $handler($player, $item);

        $player->sendActionBarMessage($this->translate($messageKey, ["0" => $count], $player));
        $player->getWorld()->addSound($player->getPosition(), new ClickSound(), [$player]);
    }
}
