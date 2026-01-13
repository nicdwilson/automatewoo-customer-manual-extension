<?php

namespace AW_Customer_Manual_Extension;

use AutomateWoo\RuleQuickFilters\Queries\AbstractQuery;
use AutomateWoo\Customer_Factory;

defined( 'ABSPATH' ) || exit;

/**
 * Customer Query class for quick filtering
 */
class CustomerQuery extends AbstractQuery {
	
	public function get_data_type() {
		return 'customer';
	}
	
	public function get_result_object( $id ) {
		return Customer_Factory::get( absint( $id ) );
	}
	
	protected function get_datastore_type() {
		return new CustomerDatastoreType();
	}
}
