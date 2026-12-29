<?php
/**
 * Loaded with --require: switch the MCP module on for this run only, without
 * touching the dfs_mcp_enabled option.
 *
 * @package domain-for-sale
 */

WP_CLI::add_wp_hook('domain_for_sale_mcp_enabled', '__return_true');
