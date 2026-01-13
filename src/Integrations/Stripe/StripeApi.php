<?php

namespace Cravens\Php\Integrations\Stripe;

use Cravens\Php\Utilities\GenericResult;
use Deprecated;
use Exception;
use Stripe\StripeClient;

class StripeApi
{
	private string       $secret_api_key;
	private StripeClient $client;

	public function __construct( string $secret_api_key )
	{
		$this->secret_api_key = $secret_api_key;

		$this->client = new StripeClient( $this->secret_api_key );
	}

	public function create_customer( string $email, string $full_name, string $description, array $meta_data = [] ): GenericResult
	{
		$result = new GenericResult();

		try
		{
			$customer     = $this->client->customers->create( [
				                                                  'email'       => $email,
				                                                  'name'        => $full_name,
				                                                  'description' => $description,
				                                                  'metadata'    => $meta_data,
			                                                  ] );
			$result->data = $customer;
		}
		catch( \Exception $e )
		{
			$result->is_error = false;
			$result->error    = $e->getMessage();
		}

		return $result;
	}

	public function retrieve_customer( string $customer_id ): GenericResult
	{
		$result = new GenericResult();

		try
		{
			$customer     = $this->client->customers->retrieve( $customer_id );
			$result->data = $customer;
		}
		catch( Exception $e )
		{
			$result->is_error = false;
			$result->error    = $e->getMessage();
		}

		return $result;
	}

	public function create_checkout_setup_session( string $customer_id, string $success_url, string $failed_url, array $payment_method_types = [ 'card' ] ): GenericResult
	{
		return $this->create_payment_intent_session( $customer_id, $success_url, $failed_url, $payment_method_types );
	}

	#[Deprecated( 'Use create_checkout_setup_session() instead' )]
	public function create_payment_intent_session( string $customer_id, string $success_url, string $failed_url, array $payment_method_types = [ 'card' ] ): GenericResult
	{
		$result = new GenericResult();

		try
		{
			$url_join_char = parse_url( $success_url, PHP_URL_QUERY ) ? '&' : '?';
			$success_url   = $success_url . $url_join_char . 'session_id={CHECKOUT_SESSION_ID}';

			$session = $this->client->checkout->sessions->create( [
				                                                      'mode'                 => 'setup',
				                                                      'currency'             => 'usd',
				                                                      'payment_method_types' => $payment_method_types,
				                                                      'customer'             => $customer_id,
				                                                      'success_url'          => $success_url,
				                                                      'cancel_url'           => $failed_url,
			                                                      ] );

			$result->data = $session;
		}
		catch( Exception $e )
		{
			$result->is_error = true;
			$result->error    = $e->getMessage();
		}

		return $result;
	}

	public function create_setup_intent( string $customer_id, array $payment_method_types = [ 'card' ] ): GenericResult
	{
		$result = new GenericResult();

		try
		{
			$setupIntent = $this->client->setupIntents->create( [
				                                                    'customer'             => $customer_id,
				                                                    'payment_method_types' => $payment_method_types,
			                                                    ] );

			$result->data = $setupIntent;
		}
		catch( Exception $e )
		{
			$result->is_error = true;
			$result->error    = $e->getMessage();
		}

		return $result;
	}

	public function get_payment_method_from_session( string $session_id ): GenericResult
	{
		$setup_intent_id = null;
		try
		{
			$session = $this->client->checkout->sessions->retrieve( $session_id, [] );
			if ( is_null( $session ) )
			{
				return GenericResult::error( 'Session not found' );
			}

			$setup_intent_id = $session->setup_intent;
		}
		catch( Exception $e )
		{
			return GenericResult::error( $e->getMessage() );
		}

		if ( is_null( $setup_intent_id ) )
		{
			return GenericResult::error( 'Setup intent not found' );
		}

		return $this->get_payment_method_from_intent( $setup_intent_id );
	}

	public function get_payment_method_from_intent( string $payment_intent_id ): GenericResult
	{
		$result = $this->get_setup_intent( $payment_intent_id );
		if ( $result->is_error )
		{
			return $result;
		}
		$setup_intent = $result->data;

		$payment_method_id = $setup_intent->payment_method;
		$result            = $this->get_payment_method( $payment_method_id );
		if ( $result->is_error )
		{
			return $result;
		}
		$stripe_payment_method = $result->data;

		$result->data = $stripe_payment_method;


		return $result;
	}

	public function get_setup_intent( string $intent_id ): GenericResult
	{
		$result = new GenericResult();

		try
		{
			$setup_intent = $this->client->setupIntents->retrieve( $intent_id, [] );

			$result->data = $setup_intent;
		}
		catch( Exception $e )
		{
			$result->is_error = true;
			$result->error    = $e->getMessage();
		}

		return $result;
	}

	public function get_payment_method( string $payment_method_id ): GenericResult
	{
		$result = new GenericResult();

		try
		{
			$stripe_payment_method = $this->client->paymentMethods->retrieve( $payment_method_id, [] );

			$result->data = $stripe_payment_method;
		}
		catch( Exception $e )
		{
			$result->is_error = true;
			$result->error    = $e->getMessage();
		}

		return $result;
	}

	public function detach_payment_method( string $payment_method_id ): GenericResult
	{
		$result = new GenericResult();

		try
		{
			$this->client->paymentMethods->detach( $payment_method_id );
		}
		catch( Exception $e )
		{
			$result->is_error = true;
			$result->error    = $e->getMessage();
		}

		return $result;
	}

	public function charge_customer( int $amount_cents, string $currency, string $customer_id, string $description, string $payment_method_id, string $payment_method_type ): GenericResult
	{
		return $this->create_payment_intent( $amount_cents, $currency, $customer_id, $description, $payment_method_id, $payment_method_type );
	}

	#[Deprecated( 'Use charge_customer() instead' )]
	public function create_payment_intent( int $amount_cents, string $currency, string $customer_id, string $description, string $payment_method_id, string $payment_method_type ): GenericResult
	{
		$result = new GenericResult();

		try
		{
			$payment_intent = $this->client->paymentIntents->create( [
				                                                         'amount'               => $amount_cents,
				                                                         'currency'             => $currency,
				                                                         'customer'             => $customer_id,
				                                                         'description'          => $description,
				                                                         'payment_method'       => $payment_method_id,
				                                                         'payment_method_types' => [ $payment_method_type ],
				                                                         'confirm'              => true,
			                                                         ] );


			$result->data = $payment_intent;
		}
		catch( Exception $e )
		{
			$result->is_error = true;
			$result->error    = $e->getMessage();
		}

		return $result;
	}

	public function create_refund( string $transaction_id ): GenericResult
	{
		$result = new GenericResult();

		try
		{
			$args = [ 'payment_intent' => $transaction_id ];

			$refund       = $this->client->refunds->create( $args );
			$result->data = $refund;

			if ( $refund->status != 'succeeded' )
			{
				$result->is_error = true;
				$result->error    = $refund->status;
			}
		}
		catch( Exception $e )
		{
			$result->is_error = true;
			$result->error    = $e->getMessage();
		}

		return $result;
	}

	public function create_connected_account(): GenericResult
	{
		try
		{
			$account = $this->client->accounts->create( [
				                                            'controller' => [
					                                            'stripe_dashboard' => [
						                                            'type' => 'express',
					                                            ],
					                                            'fees'             => [
						                                            'payer' => 'application'
					                                            ],
					                                            'losses'           => [
						                                            'payments' => 'application'
					                                            ],
				                                            ],
			                                            ] );

			return GenericResult::data( $account );
		}
		catch( Exception $e )
		{
			return GenericResult::data( $e->getMessage() );
		}
	}

	public function generate_account_link( string $connected_account_id, string $refresh_url, string $return_url ): GenericResult
	{
		try
		{
			$account_link = $this->client->accountLinks->create( [
				                                                     'account'     => $connected_account_id,
				                                                     'return_url'  => $return_url,
				                                                     'refresh_url' => $refresh_url,
				                                                     'type'        => 'account_onboarding',
			                                                     ] );

			return GenericResult::data( $account_link );
		}
		catch( Exception $e )
		{
			return GenericResult::data( $e->getMessage() );
		}
	}

	public function get_charge( string $payment_intent_id ): GenericResult
	{
		try
		{
			$payment_intent = $this->client->paymentIntents->retrieve( $payment_intent_id, [ 'expand' => [ 'charges.data' ] ] );

			return GenericResult::data( $payment_intent->latest_charge );
		}
		catch( Exception $e )
		{
			return GenericResult::data( $e->getMessage() );
		}
	}

	public function transfer_to_connected_account( string $connected_account_id, int $amount_in_cents, string $currency, string $original_transaction_id ): GenericResult
	{
		$get_charge_response = $this->get_charge( $original_transaction_id );
		if ( $get_charge_response->is_error )
		{
			return $get_charge_response;
		}
		$charge_id = $get_charge_response->data;
		try
		{
			$transfer_response = $this->client->transfers->create( [
				                                                       'amount'             => $amount_in_cents,
				                                                       'currency'           => $currency,
				                                                       'destination'        => $connected_account_id,
				                                                       'source_transaction' => $charge_id,
			                                                       ] );

			return GenericResult::data( $transfer_response );
		}
		catch( Exception $e )
		{
			return GenericResult::error( $e->getMessage() );
		}
	}
}
