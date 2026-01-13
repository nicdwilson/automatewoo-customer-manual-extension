<?php

namespace AW_Customer_Manual_Extension;

use AutomateWoo\RuleQuickFilters\QueryLoader;
use AutomateWoo\RuleQuickFilters\ClauseGenerator;

defined( 'ABSPATH' ) || exit;

/**
 * Extended QueryLoader that handles customer data type
 */
class ExtendedQueryLoader {
	
	/**
	 * Load query with customer support
	 */
	public static function load( $rule_data, $data_type ) {
		// Handle customer data type
		if ( $data_type === 'customer' ) {
			$clauses = ( new ClauseGenerator() )->generate( $rule_data, $data_type );
			return new CustomerQuery( $clauses );
		}
		
		// Fall back to original QueryLoader for other types
		return QueryLoader::load( $rule_data, $data_type );
	}
}
