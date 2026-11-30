<?php

namespace OGame\GameMessages;

use OGame\GameMessages\Abstracts\GameMessage;
use OGame\Services\Auction\AuctionCatalog;

class AuctionNotice extends GameMessage
{
    protected function initialize(): void
    {
        $this->key = 'auction_notice';
        $this->params = ['event', 'item', 'version'];
        $this->tab = 'economy';
        $this->subtab = 'economy';
    }

    public function getFrom(): string
    {
        return __('t_merchant.auctioneer');
    }

    public function getSubject(): string
    {
        return __('auction.'.$this->message->params['event']);
    }

    public function getBody(): string
    {
        $item = AuctionCatalog::display($this->message->params['item'], (int) $this->message->params['version']);
        return e($this->getSubject().' · '.$item['name']).' <a href="'.e(route('auction.index').'#inventory').'">'.e(__('auction.inventory')).'</a>';
    }
}
