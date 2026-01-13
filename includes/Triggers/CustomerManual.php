<?php

namespace AW_Customer_Manual_Extension\Triggers;

use AutomateWoo\Triggers\AbstractManual;
use AutomateWoo\Customer_Factory;
use AutomateWoo\Data_Layer;

defined( 'ABSPATH' ) || exit;

/**
 * Class CustomerManual
 *
 * Manual trigger for running workflows against customers
 *
 * @package AW_Customer_Manual_Extension
 */
class CustomerManual extends AbstractManual {

	/**
	 * Set data items available in trigger.
	 *
	 * @var array
	 */
	public $supplied_data_items = [ 'customer' ];

	/**
	 * Constructor
	 */
	public function __construct() {
		error_log( '[AW Customer Manual] CustomerManual constructor called' );
		parent::__construct();
		error_log( '[AW Customer Manual] CustomerManual constructor completed' );
	}

	/**
	 * Get primary data type.
	 *
	 * @return string
	 */
	public function get_primary_data_type() {
		error_log( '[AW Customer Manual] get_primary_data_type() called, returning: customer' );
		return 'customer';
	}

	/**
	 * Load admin details.
	 */
	public function load_admin_details() {
		error_log( '[AW Customer Manual] load_admin_details() called' );
		parent::load_admin_details();

		$this->title = __( 'Manual - Customers', 'automatewoo' );
		error_log( '[AW Customer Manual] Title set to: ' . $this->title );
	}

	/**
	 * Get data layer from primary data item.
	 *
	 * @param int $customer_id Customer ID
	 *
	 * @return Data_Layer|bool
	 */
	public function get_data_layer( $customer_id ) {
		$customer = Customer_Factory::get( absint( $customer_id ) );

		if ( ! $customer || ! $customer->get_email() ) {
			return false;
		}

		return new Data_Layer(
			[
				'customer' => $customer,
			]
		);
	}
}
