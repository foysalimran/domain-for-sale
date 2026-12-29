<?php

/**
 * What this edition gives the shared MCP module (mcp/, see
 * ThemeAtelier\DomainForSaleMcp\Edition): its namespace, version,
 * permission rule and save path.
 *
 * @package domain-for-sale
 * @subpackage domain-for-sale/src/Mcp
 */

namespace ThemeAtelier\DomainForSale\Mcp;

use ThemeAtelier\DomainForSale\Admin\Data\PostStore;
use ThemeAtelier\DomainForSale\Admin\Views\Metabox\BuyerControls;
use ThemeAtelier\DomainForSale\Admin\Views\Metabox\DomainOptions;
use ThemeAtelier\DomainForSale\Frontend\Helpers\Helpers;

if (! defined('ABSPATH')) {
    die;
}

final class McpEdition implements \ThemeAtelier\DomainForSaleMcp\Edition
{
    /**
     * The save path, created on first use.
     *
     * @var PostStore|null
     */
    private $store = null;

    /**
     * On `domain_for_sale_mcp_edition`: this edition, unless another
     * already answered.
     *
     * @param mixed $edition Current value.
     * @return mixed
     */
    public static function provide($edition)
    {
        return $edition ?: new self();
    }

    public function edition()
    {
        return 'free';
    }

    public function version()
    {
        return (string) DOMAIN_FOR_SALE_VERSION;
    }

    public function ns()
    {
        return 'ThemeAtelier\DomainForSale';
    }

    public function can_manage()
    {
        return current_user_can(Helpers::domain_for_sale_dashboard_capability());
    }

    public function store()
    {
        if (null === $this->store) {
            $this->store = new PostStore();
        }
        return $this->store;
    }

    /**
     * The Pro-only fields the free editors show but PostStore refuses
     * (PostStore::strip_pro_only_options).
     *
     * @param string $type Type slug.
     * @return string[]
     */
    public function locked_fields($type)
    {
        if ('domains' === $type) {
            return DomainOptions::pro_only_ids();
        }
        if ('listing' === $type) {
            return BuyerControls::pro_only_ids();
        }
        return [];
    }
}
