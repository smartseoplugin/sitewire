<?php
/**
 * Registers Sitewire abilities with the WordPress Abilities API.
 *
 * Every ability gets the same wrapper: group switch, read-only mode, capability
 * check, dry-run support and an audit log row.
 *
 * @package Sitewire
 */

namespace Sitewire\Abilities;

use Sitewire\Audit_Log;
use Sitewire\Plugin;
use Sitewire\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Ability registry.
 */
final class Registry {

	/**
	 * Group key => class that defines its abilities.
	 */
	const GROUPS = array(
		'site'    => Site_Abilities::class,
		'content' => Content_Abilities::class,
		'menus'   => Menu_Abilities::class,
		'media'   => Media_Abilities::class,
		'seo'     => Seo_Abilities::class,
		'options' => Option_Abilities::class,
		'files'   => File_Abilities::class,
		'users'   => User_Abilities::class,
		'code'    => Code_Abilities::class,
	);

	/**
	 * Hooks.
	 */
	public static function boot() {
		if ( ! Plugin::has_abilities_api() ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_categories' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * One category per group.
	 */
	public static function register_categories() {
		foreach ( Settings::groups() as $key => $group ) {
			wp_register_ability_category(
				'sitewire-' . $key,
				array(
					'label'       => 'Sitewire: ' . $group['label'],
					'description' => $group['description'],
				)
			);
		}
	}

	/**
	 * Register abilities of the groups that are switched on.
	 */
	public static function register_abilities() {
		$read_only = (bool) Settings::get( 'read_only', false );

		foreach ( self::GROUPS as $group => $class ) {
			if ( ! class_exists( $class ) || ! Settings::group_enabled( $group ) || ! $class::available() ) {
				continue;
			}
			foreach ( $class::definitions() as $short => $def ) {
				$readonly = ! empty( $def['readonly'] );
				if ( $read_only && ! $readonly ) {
					continue;
				}
				self::register_one( $group, 'sitewire/' . $short, $def );
			}
		}
	}

	/**
	 * Every ability definition, for the settings screen (no registration).
	 *
	 * @return array<string, array> group => [ name => label ]
	 */
	public static function catalog() {
		$out = array();
		foreach ( self::GROUPS as $group => $class ) {
			if ( ! class_exists( $class ) ) {
				continue;
			}
			foreach ( $class::definitions() as $short => $def ) {
				$out[ $group ][ 'sitewire/' . $short ] = array(
					'label'    => $def['label'],
					'readonly' => ! empty( $def['readonly'] ),
				);
			}
		}
		return $out;
	}

	/**
	 * Register one ability with the shared wrapper.
	 *
	 * @param string $group Group key.
	 * @param string $name  Full ability name.
	 * @param array  $def   Definition: label, description, input (properties), required,
	 *                      readonly, destructive, idempotent, permission, execute.
	 */
	private static function register_one( $group, $name, array $def ) {
		$properties = isset( $def['input'] ) ? $def['input'] : array();
		if ( ! empty( $def['destructive'] ) && ! isset( $properties['dry_run'] ) ) {
			$properties['dry_run'] = array(
				'type'        => 'boolean',
				'description' => 'If true, nothing is changed: you get a description of what would happen.',
				'default'     => false,
			);
		}
		$schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'default'              => array(),
		);
		if ( ! empty( $properties ) ) {
			$schema['properties'] = $properties;
		}
		if ( ! empty( $def['required'] ) ) {
			$schema['required'] = $def['required'];
		}

		wp_register_ability(
			$name,
			array(
				'label'               => $def['label'],
				'description'         => $def['description'],
				'category'            => 'sitewire-' . $group,
				'input_schema'        => $schema,
				'permission_callback' => static function ( $input = null ) use ( $name, $def ) {
					return Registry::check_permission( $name, $def, $input );
				},
				'execute_callback'    => static function ( $input = null ) use ( $name, $def ) {
					return Registry::run( $name, $def, $input );
				},
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => ! empty( $def['readonly'] ),
						'destructive' => ! empty( $def['destructive'] ),
						'idempotent'  => ! empty( $def['idempotent'] ) || ! empty( $def['readonly'] ),
					),
					'show_in_rest' => false,
					'mcp'          => array(
						'public' => true,
					),
				),
			)
		);
	}

	/**
	 * Capability check (logged when refused).
	 *
	 * @param string $name  Ability name.
	 * @param array  $def   Definition.
	 * @param mixed  $input Input.
	 * @return bool|\WP_Error
	 */
	public static function check_permission( $name, array $def, $input ) {
		$input = is_array( $input ) ? $input : array();
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$result = call_user_func( $def['permission'], $input );
		if ( true !== $result ) {
			$message = is_wp_error( $result ) ? $result->get_error_message() : 'Permission denied.';
			Audit_Log::record( $name, 'denied', $input, $message );
		}
		return $result;
	}

	/**
	 * Run the ability, catch crashes, write the audit row.
	 *
	 * @param string $name  Ability name.
	 * @param array  $def   Definition.
	 * @param mixed  $input Input.
	 * @return mixed
	 */
	public static function run( $name, array $def, $input ) {
		$input   = is_array( $input ) ? $input : array();
		$dry_run = ! empty( $input['dry_run'] );
		$start   = microtime( true );

		try {
			$result = call_user_func( $def['execute'], $input );
		} catch ( \Throwable $e ) {
			$result = new \WP_Error( 'sitewire_exception', get_class( $e ) . ': ' . $e->getMessage() );
		}

		$ms = (int) round( ( microtime( true ) - $start ) * 1000 );
		if ( is_wp_error( $result ) ) {
			Audit_Log::record( $name, 'error', $input, $result->get_error_message(), $ms, $dry_run );
		} else {
			$message = is_array( $result ) && isset( $result['message'] ) && is_string( $result['message'] ) ? $result['message'] : '';
			Audit_Log::record( $name, $dry_run ? 'dry-run' : 'success', $input, $message, $ms, $dry_run );
		}
		return $result;
	}
}
