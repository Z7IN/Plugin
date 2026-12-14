<?php
/**
 * Plugin Name: VCD E2E Helper (test only)
 * Description: Deterministic users and portal fixture for disposable Playground E2E tests.
 * Version: 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'VCD_TESTING' ) && VCD_TESTING ) {
	add_filter(
		'pre_wp_mail',
		function () {
			return true;
		},
		99
	);
}

add_action(
	'init',
	function () {
		if ( ! defined( 'VCD_TESTING' ) || ! VCD_TESTING ) {
			return;
		}
		if ( isset( $_GET['vcd_e2e'] ) && 'whoami' === $_GET['vcd_e2e'] ) {
			header( 'Content-Type: application/json' );
			$user = wp_get_current_user();
			echo wp_json_encode(
				array(
					'id'     => $user->ID,
					'login'  => $user->user_login,
					'caps'   => array_values( $user->get_role_caps() ),
					'nonces' => array(
						'save_vendor'    => wp_create_nonce( 'save_vendor' ),
						'export_current' => wp_create_nonce( 'export_current' ),
						'vcd_download'   => wp_create_nonce( 'vcd_download' ),
						'save_settings'  => wp_create_nonce( 'save_settings' ),
					),
				)
			);
			exit;
		}
		if ( ! isset( $_GET['vcd_e2e'] ) || 'fixture' !== $_GET['vcd_e2e'] ) {
			return;
		}

		$manager_name = 'vcd_manager';
		$manager_id   = username_exists( $manager_name );
		if ( ! $manager_id ) {
			$manager_id = wp_create_user( $manager_name, 'VCD-Test-Manager-2026!', 'manager@example.com' );
		} else {
			wp_update_user( array( 'ID' => $manager_id, 'user_pass' => 'VCD-Test-Manager-2026!' ) );
		}
		if ( ! is_wp_error( $manager_id ) ) {
			get_userdata( $manager_id )->set_role( 'credential_manager' );
		}

		$subscriber_id = username_exists( 'vcd_subscriber' );
		if ( ! $subscriber_id ) {
			wp_create_user( 'vcd_subscriber', 'VCD-Test-Subscriber-2026!', 'subscriber@example.com' );
		} else {
			wp_update_user( array( 'ID' => $subscriber_id, 'user_pass' => 'VCD-Test-Subscriber-2026!' ) );
		}

		$repo    = vcd_repository();
		$profile = $repo->get_profiles()[0];
		$email   = 'e2e-vendor-' . strtolower( wp_generate_password( 8, false, false ) ) . '@example.com';
		$vendor_id = $repo->save_vendor(
			array(
				'name'       => 'E2E Fictitious Vendor ' . gmdate( 'His' ),
				'contact_name' => 'Test Contact',
				'email'      => $email,
				'profile_id' => $profile->id,
			)
		);
		$tokens = new VCD_Tokens();
		$raw    = $tokens->issue( $vendor_id );
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode(
			array(
				'vendorId' => $vendor_id,
				'portal'   => $tokens->url( $raw ),
				'manager'  => array( 'username' => $manager_name, 'password' => 'VCD-Test-Manager-2026!' ),
				'subscriber' => array( 'username' => 'vcd_subscriber', 'password' => 'VCD-Test-Subscriber-2026!' ),
			)
		);
		exit;
	}
);
