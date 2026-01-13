<?php
/**
 * Plugin Name: AutomateWoo Customer Manual Extension
 * Description: Adds customer data type support for manual workflow runs
 * Version: 1.0.0
 * Author: Your Name
 * 
 * This extension adds customer data type support for manual workflow runs
 * by intercepting QueryLoader calls and providing custom query handling.
 */

defined( 'ABSPATH' ) || exit;

error_log( '[AW Customer Manual] Plugin file loaded' );

// Don't check for AutomateWoo at file load time - use hooks instead
// The plugin file is loaded before AutomateWoo is initialized, so we'll register everything via hooks

/**
 * Main extension class
 */
class AW_Customer_Manual_Extension {
	
	/**
	 * Initialize the extension
	 */
	public static function init() {
		// Override ManualWorkflowRunner methods via filter
		add_filter( 'rest_pre_dispatch', [ __CLASS__, 'handle_customer_queries' ], 5, 3 );
	}
	
	/**
	 * Add customer manual trigger via filter
	 */
	public static function add_customer_manual_trigger( $triggers ) {
		error_log( '[AW Customer Manual] Filter called. Current triggers: ' . implode( ', ', array_keys( $triggers ) ) );
		
		// Ensure trigger class is loaded
		$trigger_file = __DIR__ . '/includes/Triggers/CustomerManual.php';
		error_log( '[AW Customer Manual] Trigger file path: ' . $trigger_file );
		error_log( '[AW Customer Manual] Trigger file exists: ' . ( file_exists( $trigger_file ) ? 'YES' : 'NO' ) );
		error_log( '[AW Customer Manual] Trigger class exists before require: ' . ( class_exists( 'AW_Customer_Manual_Extension\Triggers\CustomerManual' ) ? 'YES' : 'NO' ) );
		
		if ( file_exists( $trigger_file ) && ! class_exists( 'AW_Customer_Manual_Extension\Triggers\CustomerManual' ) ) {
			error_log( '[AW Customer Manual] Loading trigger class file...' );
			require_once $trigger_file;
			error_log( '[AW Customer Manual] Trigger class exists after require: ' . ( class_exists( 'AW_Customer_Manual_Extension\Triggers\CustomerManual' ) ? 'YES' : 'NO' ) );
		}
		
		// Check if AbstractManual is available
		error_log( '[AW Customer Manual] AbstractManual class exists: ' . ( class_exists( 'AutomateWoo\Triggers\AbstractManual' ) ? 'YES' : 'NO' ) );
		
		// Register the trigger with the full class name
		// Only register if the class exists
		if ( class_exists( 'AW_Customer_Manual_Extension\Triggers\CustomerManual' ) ) {
			$triggers['customer_manual'] = 'AW_Customer_Manual_Extension\Triggers\CustomerManual';
			error_log( '[AW Customer Manual] Successfully registered customer_manual trigger' );
		} else {
			error_log( '[AW Customer Manual] ERROR: Trigger class does not exist, cannot register' );
		}
		
		error_log( '[AW Customer Manual] Returning triggers: ' . implode( ', ', array_keys( $triggers ) ) );
		
		return $triggers;
	}
	
	/**
	 * Handle customer queries before they hit QueryLoader
	 * 
	 * This intercepts REST API requests and handles customer data type
	 * queries before QueryLoader throws an exception
	 */
	public static function handle_customer_queries( $result, $server, $request ) {
		// Only handle AutomateWoo manual workflow endpoints
		if ( strpos( $request->get_route(), '/automatewoo/v1/manual-workflow-runner/' ) === false ) {
			return $result;
		}
		
		// Get workflow ID from request
		$workflow_id = $request->get_param( 'workflow' );
		if ( ! $workflow_id ) {
			// Try to extract from route
			preg_match( '/(\d+)/', $request->get_route(), $matches );
			$workflow_id = isset( $matches[1] ) ? $matches[1] : null;
		}
		
		if ( ! $workflow_id ) {
			return $result;
		}
		
		// Get workflow and check if it uses customer data type
		$workflow = new \AutomateWoo\Workflow( $workflow_id );
		if ( ! $workflow->exists ) {
			return $result;
		}
		
		$trigger = $workflow->get_trigger();
		if ( ! $trigger || ! $trigger instanceof \AutomateWoo\Triggers\ManualInterface ) {
			return $result;
		}
		
		$data_type = $trigger->get_primary_data_type();
		
		// If not customer, let it proceed normally
		if ( $data_type !== 'customer' ) {
			return $result;
		}
		
		// Handle customer queries ourselves
		$handler = new AW_Customer_Manual_Handler( $workflow, $trigger );
		
		// Route to appropriate handler method
		if ( strpos( $request->get_route(), 'quick-filter-data' ) !== false ) {
			return $handler->get_quick_filter_data( $request );
		} elseif ( strpos( $request->get_route(), 'find-matches' ) !== false ) {
			return $handler->find_matches( $request );
		}
		
		return $result;
	}
}

/**
 * Handler for customer manual workflow queries
 */
class AW_Customer_Manual_Handler {
	
	protected $workflow;
	protected $trigger;
	
	public function __construct( $workflow, $trigger ) {
		$this->workflow = $workflow;
		$this->trigger = $trigger;
	}
	
	/**
	 * Get quick filter data for customer workflow
	 */
	public function get_quick_filter_data( $request ) {
		try {
			$data_type = 'customer';
			$quick_filter_query = \AW_Customer_Manual_Extension\ExtendedQueryLoader::load( $this->workflow->get_rule_data(), $data_type );
			$result_counts = [];
			
			foreach ( $quick_filter_query->get_results_counts_for_each_rule_group() as $group_number => $count ) {
				$result_counts[] = [
					'group_number' => $group_number,
					'count'        => $count,
				];
			}
			
			return rest_ensure_response( [
				'primaryDataType'      => $data_type,
				'possibleResultCounts' => $result_counts,
			] );
		} catch ( \Exception $e ) {
			return new \WP_Error( 
				'rest_error', 
				$e->getMessage(), 
				[ 'status' => 500 ] 
			);
		}
	}
	
	/**
	 * Find matches for customer workflow
	 */
	public function find_matches( $request ) {
		try {
			$rule_group = $request->get_param( 'rule_group' );
			$offset     = $request->get_param( 'offset' );
			$batch_size = $request->get_param( 'batch_size' );
			
			$data_type = \AutomateWoo\DataTypes\DataTypes::get( 'customer' );
			$data_type_singular_name = $data_type->get_singular_name();
			$quick_filter_query = \AW_Customer_Manual_Extension\ExtendedQueryLoader::load( $this->workflow->get_rule_data(), 'customer' );
			$results = [];
			
			foreach ( $quick_filter_query->get_results_by_rule_group( $rule_group, $batch_size, $offset ) as $item ) {
				// Validate workflow for this customer
				$this->workflow->setup( $this->trigger->get_data_layer( $item->get_id() ) );
				
				if ( $this->workflow->validate_workflow() ) {
					// Get customer edit URL (customers don't have standard edit URLs)
					$url = admin_url( 'admin.php?page=automatewoo-customers&customer=' . $item->get_id() );
					
					$results[] = [
						'id'           => $item->get_id(),
						'singularName' => $data_type_singular_name,
						'url'          => $url,
					];
				}
				
				$this->workflow->cleanup();
			}
			
			return rest_ensure_response( $results );
		} catch ( \Exception $e ) {
			return new \WP_Error( 
				'rest_error', 
				$e->getMessage(), 
				[ 'status' => 500 ] 
			);
		}
	}
}

// Load query classes only when AutomateWoo is available
if ( class_exists( 'AutomateWoo\RuleQuickFilters\Queries\AbstractQuery' ) ) {
	require_once __DIR__ . '/includes/ExtendedQueryLoader.php';
	require_once __DIR__ . '/includes/Queries/CustomerQuery.php';
	require_once __DIR__ . '/includes/Queries/CustomerDatastoreType.php';
}

// Register trigger filter early - must be before Triggers::init() is called
// The filter is applied when Triggers::load_includes() is called
// Use plugins_loaded to ensure AutomateWoo is available, but register the filter regardless
// The filter will check if classes are available when it runs
add_action( 'plugins_loaded', function() {
	error_log( '[AW Customer Manual] plugins_loaded hook fired (priority 5)' );
	
	// Check if AutomateWoo is loaded by checking for the main class or function
	$aw_available = class_exists( 'AutomateWoo\AutomateWoo' ) || function_exists( 'AW' );
	error_log( '[AW Customer Manual] AutomateWoo\AutomateWoo exists: ' . ( class_exists( 'AutomateWoo\AutomateWoo' ) ? 'YES' : 'NO' ) );
	error_log( '[AW Customer Manual] AW() function exists: ' . ( function_exists( 'AW' ) ? 'YES' : 'NO' ) );
	error_log( '[AW Customer Manual] AutomateWoo available: ' . ( $aw_available ? 'YES' : 'NO' ) );
	
	// Register the filter regardless - it will check for classes when it runs
	// This ensures the filter is registered before Triggers::init() is called
	error_log( '[AW Customer Manual] Registering automatewoo/triggers filter' );
	add_filter( 'automatewoo/triggers', [ 'AW_Customer_Manual_Extension', 'add_customer_manual_trigger' ], 10 );
	
}, 5 ); // Priority 5 to run early, before AutomateWoo initializes

// Initialize extension only after AutomateWoo is loaded
add_action( 'automatewoo_init', function() {
	// Ensure query classes are loaded
	if ( class_exists( 'AutomateWoo\RuleQuickFilters\Queries\AbstractQuery' ) ) {
		if ( ! class_exists( 'AW_Customer_Manual_Extension\ExtendedQueryLoader' ) ) {
			require_once __DIR__ . '/includes/ExtendedQueryLoader.php';
			require_once __DIR__ . '/includes/Queries/CustomerQuery.php';
			require_once __DIR__ . '/includes/Queries/CustomerDatastoreType.php';
		}
	}
	
	AW_Customer_Manual_Extension::init();
} );

// Load trigger class when AutomateWoo trigger classes are available
add_action( 'plugins_loaded', function() {
	error_log( '[AW Customer Manual] plugins_loaded hook fired (priority 20)' );
	error_log( '[AW Customer Manual] AbstractManual exists: ' . ( class_exists( 'AutomateWoo\Triggers\AbstractManual' ) ? 'YES' : 'NO' ) );
	
	if ( class_exists( 'AutomateWoo\Triggers\AbstractManual' ) ) {
		if ( ! class_exists( 'AW_Customer_Manual_Extension\Triggers\CustomerManual' ) ) {
			error_log( '[AW Customer Manual] Loading trigger class in plugins_loaded hook' );
			require_once __DIR__ . '/includes/Triggers/CustomerManual.php';
			error_log( '[AW Customer Manual] Trigger class loaded: ' . ( class_exists( 'AW_Customer_Manual_Extension\Triggers\CustomerManual' ) ? 'YES' : 'NO' ) );
		} else {
			error_log( '[AW Customer Manual] Trigger class already exists' );
		}
	} else {
		error_log( '[AW Customer Manual] AbstractManual not available yet in plugins_loaded' );
	}
}, 20 );

// Also try loading on automatewoo_init as a fallback
add_action( 'automatewoo_init', function() {
	error_log( '[AW Customer Manual] automatewoo_init - ensuring trigger class is loaded' );
	if ( class_exists( 'AutomateWoo\Triggers\AbstractManual' ) ) {
		if ( ! class_exists( 'AW_Customer_Manual_Extension\Triggers\CustomerManual' ) ) {
			error_log( '[AW Customer Manual] Loading trigger class in automatewoo_init hook' );
			require_once __DIR__ . '/includes/Triggers/CustomerManual.php';
		}
	}
}, 1 ); // Priority 1 to run very early

// Debug: Log when automatewoo_init fires
add_action( 'automatewoo_init', function() {
	error_log( '[AW Customer Manual] automatewoo_init hook fired' );
	
	// Check what manual triggers are available
	if ( class_exists( 'AutomateWoo\Triggers' ) ) {
		$manual_triggers = \AutomateWoo\Triggers::get_manual_triggers();
		error_log( '[AW Customer Manual] Manual triggers found: ' . count( $manual_triggers ) );
		foreach ( $manual_triggers as $trigger ) {
			if ( $trigger ) {
				error_log( '[AW Customer Manual] - Trigger: ' . $trigger->get_name() . ' (Primary data type: ' . $trigger->get_primary_data_type() . ')' );
			}
		}
		
		// Check if our trigger is in the registry
		$our_trigger = \AutomateWoo\Triggers::get( 'customer_manual' );
		error_log( '[AW Customer Manual] customer_manual trigger in registry: ' . ( $our_trigger ? 'YES' : 'NO' ) );
		if ( $our_trigger ) {
			error_log( '[AW Customer Manual] customer_manual trigger class: ' . get_class( $our_trigger ) );
			error_log( '[AW Customer Manual] customer_manual trigger primary data type: ' . $our_trigger->get_primary_data_type() );
		}
	}
}, 5 );
