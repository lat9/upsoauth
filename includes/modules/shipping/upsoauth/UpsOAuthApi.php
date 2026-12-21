<?php
// -----
// API/Rate-generation interfaces that support shipping modules that use the
// UPS RESTful API with OAuth authentication.
//
// Last updated: v1.5.0
//
// Copyright 2023-2026, Vinos de Frutas Tropicales
//
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

class UpsOAuthApi extends base
{
    // -----
    // Constants that define the test and production endpoints for the API requests.
    //
    const ENDPOINT_TEST = 'https://wwwcie.ups.com/';
    const ENDPOINT_PRODUCTION = 'https://onlinetools.ups.com/';

    // -----
    // Constants used when making the various API requests to UPS; appended to the currently
    // configured endpoint.
    //
    const API_OAUTH_TOKEN = 'security/v1/oauth/token';
    const API_RATING = 'api/rating/v2409/Shoptimeintransit';    //- Gives *all* UPS shipping methods for a given From->To address.
    const API_RATING_SUBVERSION = '2409';

    protected string $endpoint;

    protected string $currencyCode;

    protected array $packagingTypes;
    protected array $pickupMethods;
    protected array $serviceCodes;

    /**
     * Indicates the type of ETA included, if configured. Initially set to 'days'
     * but set to 'date' if any of the quotes are found to be Saturday delivery.
     *
     * @var string
     */
    protected string $etaType = 'days';

    protected bool $debug;
    protected string $logfile;

    // -----
    // This value indicates the API version, which is not necessarily the same as the version of the
    // shipping-module itself.  It'll be updated if any new methods are introduced or additional
    // parameters added to existing methods.
    //
    private string $upsOAuthApiVersion = '1.5.0';

    // -----
    // Class constructor:
    //
    // - $endpoint_type: Identifies whether the test ('Test') or production (anything else) URL is to be used for API requests.
    // - $debug: Indicates whether ((bool)true) or not the class debug is to be enabled.
    // - $debug_logfile: Identifies the filename (including path) to which debug output is to be written.
    //
    public function __construct(string $endpoint_type, bool $debug, string $debug_logfile)
    {
        $this->endpoint = ($endpoint_type === 'Test') ? self::ENDPOINT_TEST : self::ENDPOINT_PRODUCTION;

        $this->debug = ($debug === true);
        $this->logfile = $debug_logfile;
        $this->currencyCode = $this->zenConfig('DEFAULT_CURRENCY');

        $this->initializeValueMappings();
    }

    // -----
    // This method returns the *private* API version, which indicates the version
    // associated with class methods *in this base class*.  It cannot be overridden
    // by a class extension, but the value returned can be used by class extensions
    // to "do the right thing" if/when another method or method-parameter is introduced.
    //
    final public function getUpsOAuthApiVersion(): string
    {
        return $this->upsOAuthApiVersion;
    }

    protected function initializeValueMappings(): void
    {
        // -----
        // UPS "Pickup Methods", mapped from the MODULE_SHIPPING_UPSOAUTH_PICKUP_METHOD configuration
        // setting.
        //
        $this->pickupMethods = [
            'Daily Pickup' => '01',
            'Customer Counter' => '03',
            'One Time Pickup' => '06',
            'On Call Air Pickup' => '07',
            'Letter Center' => '19',
            'Air Service Center' => '20'
        ];

        // -----
        // UPS "Packaging Types", mapped from the MODULE_SHIPPING_UPSOAUTH_PACKAGE_TYPE configuration
        // setting.
        //
        $this->packagingTypes = [
            'Unknown' => '00',
            'UPS Letter' => '01',
            'Customer Package' => '02',
            'UPS Tube' => '03',
            'UPS Pak' => '04',
            'UPS Express Box' => '21',
            'UPS 25kg Box' => '24',
            'UPS 10kg Box' => '25'
        ];

        // -----
        // Human-readable Service Code lookup table. The values returned by the Rates and Service "shop" method are numeric.
        // Using these codes, and the administratively defined Origin, the proper human-readable service name is returned.
        //
        // Notes:
        // 1) The origin specified in the admin configuration affects only the product name as displayed to the user.
        // 2) These code-to-name correlations were last verified with the "UPS Rating Package RESTful Developer Guide" dated 2023-02-17.
        //
        $this->serviceCodes = [
            // US Origin
            'US Origin' => [
                '01' => MODULE_SHIPPING_UPSOAUTH_SC_US_ORIGIN_01,
                '02' => MODULE_SHIPPING_UPSOAUTH_SC_US_ORIGIN_02,
                '03' => MODULE_SHIPPING_UPSOAUTH_SC_US_ORIGIN_03,
                '07' => MODULE_SHIPPING_UPSOAUTH_SC_US_ORIGIN_07,
                '08' => MODULE_SHIPPING_UPSOAUTH_SC_US_ORIGIN_08,
                '11' => MODULE_SHIPPING_UPSOAUTH_SC_US_ORIGIN_11,
                '12' => MODULE_SHIPPING_UPSOAUTH_SC_US_ORIGIN_12,
                '13' => MODULE_SHIPPING_UPSOAUTH_SC_US_ORIGIN_13,
                '14' => MODULE_SHIPPING_UPSOAUTH_SC_US_ORIGIN_14,
                '54' => MODULE_SHIPPING_UPSOAUTH_SC_US_ORIGIN_54,
                '59' => MODULE_SHIPPING_UPSOAUTH_SC_US_ORIGIN_59,
                '65' => MODULE_SHIPPING_UPSOAUTH_SC_US_ORIGIN_65
            ],
            // Canada Origin
            'Canada Origin' => [
                '01' => MODULE_SHIPPING_UPSOAUTH_SC_CA_ORIGIN_01,
                '02' => MODULE_SHIPPING_UPSOAUTH_SC_CA_ORIGIN_02,
                '07' => MODULE_SHIPPING_UPSOAUTH_SC_CA_ORIGIN_07,
                '08' => MODULE_SHIPPING_UPSOAUTH_SC_CA_ORIGIN_08,
                '11' => MODULE_SHIPPING_UPSOAUTH_SC_CA_ORIGIN_11,
                '12' => MODULE_SHIPPING_UPSOAUTH_SC_CA_ORIGIN_12,
                '13' => MODULE_SHIPPING_UPSOAUTH_SC_CA_ORIGIN_13,
                '14' => MODULE_SHIPPING_UPSOAUTH_SC_CA_ORIGIN_14,
                '54' => MODULE_SHIPPING_UPSOAUTH_SC_CA_ORIGIN_54,
                '65' => MODULE_SHIPPING_UPSOAUTH_SC_CA_ORIGIN_65
            ],
            // European Union Origin
            'European Union Origin' => [
                '07' => MODULE_SHIPPING_UPSOAUTH_SC_EU_ORIGIN_07,
                '08' => MODULE_SHIPPING_UPSOAUTH_SC_EU_ORIGIN_08,
                '11' => MODULE_SHIPPING_UPSOAUTH_SC_EU_ORIGIN_11,
                '54' => MODULE_SHIPPING_UPSOAUTH_SC_EU_ORIGIN_54,
                '65' => MODULE_SHIPPING_UPSOAUTH_SC_EU_ORIGIN_65
            ],
            // Puerto Rico Origin
            'Puerto Rico Origin' => [
                '01' => MODULE_SHIPPING_UPSOAUTH_SC_PR_ORIGIN_01,
                '02' => MODULE_SHIPPING_UPSOAUTH_SC_PR_ORIGIN_02,
                '03' => MODULE_SHIPPING_UPSOAUTH_SC_PR_ORIGIN_03,
                '07' => MODULE_SHIPPING_UPSOAUTH_SC_PR_ORIGIN_07,
                '08' => MODULE_SHIPPING_UPSOAUTH_SC_PR_ORIGIN_08,
                '14' => MODULE_SHIPPING_UPSOAUTH_SC_PR_ORIGIN_14,
                '54' => MODULE_SHIPPING_UPSOAUTH_SC_PR_ORIGIN_54,
                '65' => MODULE_SHIPPING_UPSOAUTH_SC_PR_ORIGIN_65
            ],
            // Mexico Origin
            'Mexico Origin' => [
                '07' => MODULE_SHIPPING_UPSOAUTH_SC_MX_ORIGIN_07,
                '08' => MODULE_SHIPPING_UPSOAUTH_SC_MX_ORIGIN_08,
                '11' => MODULE_SHIPPING_UPSOAUTH_SC_MX_ORIGIN_11,
                '54' => MODULE_SHIPPING_UPSOAUTH_SC_MX_ORIGIN_54,
                '65' => MODULE_SHIPPING_UPSOAUTH_SC_MX_ORIGIN_65
            ],
            // All other origins
            'All other origins' => [
                '07' => MODULE_SHIPPING_UPSOAUTH_SC_OTHER_ORIGIN_07,
                '08' => MODULE_SHIPPING_UPSOAUTH_SC_OTHER_ORIGIN_08,
                '11' => MODULE_SHIPPING_UPSOAUTH_SC_OTHER_ORIGIN_11,
                '54' => MODULE_SHIPPING_UPSOAUTH_SC_OTHER_ORIGIN_54,
                '65' => MODULE_SHIPPING_UPSOAUTH_SC_OTHER_ORIGIN_65
            ],
        ];
    }

    public function setCurrencyCode(string $currency_code): void
    {
        $this->currencyCode = $currency_code;
    }

    public function getUpsEndpoint(): string
    {
        return $this->endpoint;
    }

    // -----
    // Retrieves an OAuth token from UPS to use in follow-on requests, returning that value to
    // the caller.
    //
    public function getOAuthToken(string $client_id, string $client_secret): bool|stdClass
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded',
                'x-merchant-id: ' . $client_id,
                'Authorization: Basic ' . base64_encode($client_id . ':' . $client_secret)
            ],
            CURLOPT_POSTFIELDS => 'grant_type=client_credentials',
            CURLOPT_URL => $this->endpoint . self::API_OAUTH_TOKEN,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'POST',
        ]);

        $response = curl_exec($ch);
        $token = false;
        if ($response === false) {
            $this->debugLog('CURL error requesting Token (' . curl_errno($ch) . ', ' . curl_error($ch) . ')');
        } else {
            $token = json_decode($response);
        }

        return $token;
    }

    // -----
    // Retrieve the requested UPS quotes.  This method will return either a JSON-decoded
    // object that represents the received quote information or (bool)false if an error, either
    // CURL or UPS, is indicated.
    //
    public function getAllUpsQuotes(string $oauth_token): bool|stdClass
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $oauth_token,
                'Content-Type: application/json',
                'transId: string',
                'transactionSrc: testing',
            ],
            CURLOPT_POSTFIELDS => $this->buildRateRequest(),
            //  CURLOPT_URL => "https://wwwcie.ups.com/api/rating/" . $version . "/" . $requestoption . "?" . http_build_query($query),
            CURLOPT_URL => $this->endpoint . self::API_RATING,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'POST',
        ]);

        $response = curl_exec($ch);
        if ($response === false) {
            $this->debugLog('CURL error requesting Rates (' . curl_errno($ch) . ', ' . curl_error($ch) . ')');
            $response_details = false;
        } else {
            $response_details = json_decode($response);
            $this->debugLog(json_encode($response_details, JSON_PRETTY_PRINT), true);
            if (!isset($response_details->response->errors) && (!isset($response_details->RateResponse->RatedShipment) || !is_array($response_details->RateResponse->RatedShipment))) {
                $response_details = false;
            }
        }

        return $response_details;
    }

    // -----
    // This function builds an array containing the to-be-issued Rate Request, returning
    // that array in a JSON-encoded format.
    //
    protected function buildRateRequest(): string
    {
        global $order, $shipping_num_boxes, $shipping_weight;

        // -----
        // UPS shipping addresses in Puerto Rico require a country-code of 'PR'
        // along with a state-code of 'PR'. If an address is submitted with a
        // country-code of 'US', change that for the shipping quote request.
        //
        $state_province_code = zen_get_zone_code((int)$order->delivery['country']['id'], (int)$order->delivery['zone_id'], '');
        $country_code = $order->delivery['country']['iso_code_2'];
        if ($state_province_code === 'PR' && $country_code === 'US') {
            $country_code = 'PR';
        }

        $rate_request = [
            'RateRequest' => [
                'Request' => [
                    'SubVersion' => self::API_RATING_SUBVERSION,
                    'TransactionReference' => [
                        'CustomerContext' => 'CustomerContext',
                        'TransactionIdentifier' => 'TransactionIdentifier'
                    ],
                ],
                'PickupType' => [
                    'Code' => $this->pickupMethods[$this->getPickupMethod()],
                ],
                'CustomerClassification' => [
                    'Code' => $this->getCustomerClassificationCode(),
                ],
                'Shipment' => [
                    'Shipper' => [
                        'Address' => $this->getOriginShippingAddress(),
                    ],
                    // -----
                    // When rates are requested from the shipping-estimator, the city isn't set and the postcode might not be.  Provide
                    // defaults for the request.
                    //
                    'ShipTo' => [
                        'Address' => [
                            'City' => (!empty($order->delivery['city'])) ? $order->delivery['city'] : '',
                            'StateProvinceCode' => $state_province_code,
                            'PostalCode' => (!empty($order->delivery['postcode'])) ? $order->delivery['postcode'] : '',
                            'CountryCode' => $country_code,
                        ]
                    ],
                   'DeliveryTimeInformation' => [
                        'PackageBillType' => '03',  //- '02': Document only, '03': Non-Document
                    ],
                ],
            ],
        ];

        // -----
        // Include the ResidentialAddressIndicator, if so (er) indicated.
        //
        if ((bool)$this->isResidentialAddress() === true) {
            $rate_request['RateRequest']['Shipment']['ShipTo']['Address']['ResidentialAddressIndicator'] = 'Y';
        }

        $shipper_number = $this->getShipperNumber();
        if ($shipper_number !== '') {
            $rate_request['RateRequest']['Shipment']['Shipper']['ShipperNumber'] = $shipper_number;
            $rate_request['RateRequest']['Shipment']['PaymentDetails']['ShipmentCharge']['Type'] = '01';    //- Transportation
            $rate_request['RateRequest']['Shipment']['PaymentDetails']['ShipmentCharge']['BillShipper']['AccountNumber'] = $shipper_number;
            $rate_request['RateRequest']['Shipment']['ShipmentRatingOptions']['NegotiatedRatesIndicator'] = 'Y';
        }

        // -----
        // Determine the overall package value; it's required for international
        // shipments and does no harm on domestic.  First calculate a per-package
        // value, based on the overall value divided by the number of boxes.
        //
        // These values are sent in the API as whole currency values (no decimal
        // digits).
        //
        $shipment_value = 0;
        if (isset($order->info['subtotal'])) {
            $shipment_value = ceil($order->info['subtotal']);
        } elseif (isset($_SESSION['cart']->total)) {
            $shipment_value = ceil($_SESSION['cart']->total);
        }

        $package_value = number_format(ceil($shipment_value / $shipping_num_boxes), 0, '.', '');
        $shipment_value = $package_value * $shipping_num_boxes;
        $rate_request['RateRequest']['Shipment']['InvoiceLineTotal'] = [
            'CurrencyCode' => $this->currencyCode,
            'MonetaryValue' => (string)$shipment_value,
        ];

        // -----
        // Add the shipment's overall weight; required for international shipments!
        //
        $rate_request['RateRequest']['Shipment']['ShipmentTotalWeight'] = [
           'UnitOfMeasurement' => [
                'Code' => $this->getWeightUnit(),
            ],
            'Weight' => number_format($shipping_weight * $shipping_num_boxes, 5, '.', ''),
        ];

        // -----
        // Build the 'base' Package information.  It's the same for each of the shipping boxes.
        //
        $package_info = [
            'PackagingType' => [
                'Code' => $this->packagingTypes[$this->getPackageType()],
            ],
            'PackageWeight' => [
                'UnitOfMeasurement' => [
                    'Code' => $this->getWeightUnit(),
                ],
                'Weight' => number_format($shipping_weight, 5, '.', ''),
            ],
        ];
        if ($this->packagesAreInsured() === true) {
            $package_info['PackageServiceOptions'] = [
                'DeclaredValue' => [
                    'CurrencyCode' => $this->currencyCode,
                    'MonetaryValue' => $package_value,
                ],
            ];
        }

        $dimensions = $this->getPackageDimensions();
        if ($dimensions !== null) {
            $package_info['Dimensions'] = $dimensions;
        }

        // -----
        // Now, add the package(s) to the request (one for each shipping-box).
        //
        $rate_request['RateRequest']['Shipment']['Package'] = [];
        for ($i = 0; $i < $shipping_num_boxes; $i++) {
            $rate_request['RateRequest']['Shipment']['Package'][] = $package_info;
        }

        // -----
        // Give a watching observer the opportunity to make changes to the request, prior to its JSON-encoding.
        //
        $this->notify('NOTIFY_SHIPPING_UPSOAUTH_RATE_REQUEST', $order, $rate_request);

        // -----
        // Write the to-be-issued request for debug.
        //
        $this->debugLog('RAW Rate Request' . "\n" . json_encode($rate_request, JSON_PRETTY_PRINT), true);

        return json_encode($rate_request);
    }
    protected function isResidentialAddress(): bool
    {
        return $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_QUOTE_TYPE') === 'Residential';
    }

    // -----
   // Queries the cart's products to find the largest dimensions (L x W x H) across all items.
   // Only products with all three dimensions > 0 are considered.
   // Returns an array suitable for inclusion as a UPS 'Dimensions' element, or null if no
   // valid dimensions are found.
   //
   // Zen Cart stores dimensions in the products table as:
   //   products_length, products_width, products_height (decimal)
   //   products_dim_type ('in' or 'cm')
   //
   protected function getPackageDimensions(): ?array
   {
        global $order, $db, $sniffer;

        if (empty($order->products)) {
            return null;
        }

        if ($this->zenConfig('MODULE_SHIPPING_UPSOAUTH_ENABLE_DIMENSIONAL') !== 'true') {
            return null;
        }

        if (!$sniffer->field_exists(TABLE_PRODUCTS, 'products_length') || !$sniffer->field_exists(TABLE_PRODUCTS, 'products_width') || !$sniffer->field_exists(TABLE_PRODUCTS, 'products_height')) {
            return null;
        }

        $products_id_array = [];
        foreach ($order->products as $product) {
            $products_id_array [] = (int)$product['id'];
        }
        $result = $db->Execute(
            "SELECT MAX(products_length) AS max_length, MAX(products_width) AS max_width, MAX(products_height) AS max_height, COUNT(products_id) AS num_products
               FROM " . TABLE_PRODUCTS . "
              WHERE products_id IN (" . implode(',', array_unique($products_id_array)) . ")
                AND products_length IS NOT NULL
                AND products_length > 0
                AND products_width IS NOT NULL
                AND products_width > 0
                AND products_height IS NOT NULL
                AND products_height > 0"
        );
        if ((int)$result->fields['num_products'] === 0) {
            return null;
        }

        $max_length = (float)$result->fields['max_length'];
        $max_width  = (float)$result->fields['max_width'];
        $max_height = (float)$result->fields['max_height'];

        return [
            'UnitOfMeasurement' => [
                'Code' => $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_DIMENSION_UNIT'),
            ],
            'Length' => number_format($max_length, 2, '.', ''),
            'Width'  => number_format($max_width,  2, '.', ''),
            'Height' => number_format($max_height, 2, '.', ''),
        ];
    }

    // -----
    // From *all* UPS quotes returned, grab only those that the store owner is interested in.  Returns
    // an array of the 'interesting' quotes or (bool)false if none of the returned quotes were
    // 'interesting'.
    //
    public function getConfiguredUpsQuotes(mixed $all_ups_quotes): bool|array
    {
        $quotes = [];
        $ups_service_types = $this->getServiceTypes();
        $ups_shipping_origin = $this->getShippingOrigin();
        $saturday_delivery_enabled = $this->saturdayDeliveriesEnabled();
        foreach ($all_ups_quotes->RateResponse->RatedShipment as $next_shipment) {
            $service_code = $next_shipment->Service->Code;
            if (strpos($ups_service_types, "[$service_code]") === false) {
                continue;
            }

            $is_saturday_delivery = '0';
            if ($saturday_delivery_enabled === true && $this->isSaturdayQuote($next_shipment)) {
                $is_saturday_delivery = '1';
                $this->etaType = 'date';
            }

            $quotes[$service_code . $is_saturday_delivery] = [
                'cost' => $this->getShipmentCost($next_shipment),
                'business_days_in_transit' => $this->getDaysInTransit($next_shipment),
                'estimated_arrival' => $this->getEstimatedArrivalDate($next_shipment),
                'is_saturday_delivery' => (bool)$is_saturday_delivery,
                'title' => $this->serviceCodes[$ups_shipping_origin][$service_code],
            ];
        }

        $this->debugLog('getConfiguredUpsQuotes, returning: ' . "\n" . var_export($quotes, true));
        return (count($quotes) === 0) ? false : $quotes;
    }
    protected function isSaturdayQuote(object $next_shipment): bool
    {
        return !empty($next_shipment->TimeInTransit->ServiceSummary->SaturdayDelivery);
    }
    protected function getEstimatedArrivalDate(object $next_shipment): bool|string
    {
        $estimated_arrival = $next_shipment->TimeInTransit->ServiceSummary->EstimatedArrival->Arrival->Date ?? false;

        // -----
        // If supplied, the arrival date is in yyyymmdd format.
        //
        if ($estimated_arrival !== false) {
            $estimated_arrival = zen_date_long(substr($estimated_arrival, 0, 4) . '-' . substr($estimated_arrival, 4, 2) . '-' . substr($estimated_arrival, -2));
        }
        return $estimated_arrival;
    }

    protected function getHandlingFee(string $service_code): string
    {
        $handling_fee = trim($this->zenConfig("MODULE_SHIPPING_UPSOAUTH_HANDLING_FEE_$service_code", ''));
        $percentage_char = str_ends_with($handling_fee, '%') ? '%' : '';
        $minus_sign = str_starts_with($handling_fee, '-') ? '-' : '';
        $handling_fee = rtrim(ltrim($handling_fee, '-'), '%');
        $handling_fee = preg_replace('/[^0-9.]/', '', $handling_fee);
        return ($handling_fee === '' || !is_numeric($handling_fee)) ? '0' : ($minus_sign . $handling_fee . $percentage_char);
    }
    protected function getTransitWeightDisplayOptions(): string
    {
        return $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_OPTIONS', '');
    }
    public function getShippingMethodsFromQuotes(string $method, array $ups_quotes): array
    {
        global $shipping_num_boxes;
        $per_box_multiplier = ($this->zenConfig('MODULE_SHIPPING_UPSOAUTH_HANDLING_APPLIES') === 'Box') ? $shipping_num_boxes : 1;

        // -----
        // Create the array that maps the UPS service codes to their names.
        //
        $methods = [];
        foreach ($ups_quotes as $service_code => $quote_info) {
            // -----
            // Strip the trailing 'x' from the service_code. 0 implies a non-Saturday
            // delivery; 1 indicates a Saturday delivery.
            //
            $service_code = substr($service_code, 0, -1);

            // -----
            // Any handling-fee can be represented as either a fixed or a percentage.  Determine which
            // and set the fee's adder/multiplier value for the current shipping method.
            //
            // Note that no checking of malformed values is performed; PHP Warnings and Notices will be
            // issued if the value's not numeric or a percentage value doesn't end in %.
            //
            if (strpos($this->getHandlingFee($service_code), '%') === false) {
                $handling_fee_adder = $this->getHandlingFee($service_code) * $per_box_multiplier;
                $handling_fee_multiplier = 1;
            } else {
                $handling_fee_adder = 0;
                $handling_fee_multiplier = 1 + (rtrim($this->getHandlingFee($service_code), '%') / 100);
            }

            $type = $quote_info['title'];
            $cost = $quote_info['cost'];
            $current_method = $this->getCurrentMethodQuote($quote_info, $method, $type, $cost, $handling_fee_multiplier, $handling_fee_adder);
            if ($method === '' || $method === $current_method['id']) {
                $methods[] = $current_method;
            }
        }
        return $methods;
    }

    protected function getCurrentMethodQuote(array $quote_info, $method, $type, $cost, $handling_fee_multiplier, $handling_fee_adder): array
    {
        $title = $type;
        $eta_supplied = false;
        if (strpos($this->getTransitWeightDisplayOptions(), 'transit') !== false) {
            if ($this->etaType === 'days') {
                if ($quote_info['business_days_in_transit'] !== false) {
                    $eta_supplied = true;
                    $title .= sprintf(MODULE_SHIPPING_UPSOAUTH_ETA_TEXT, (int)$quote_info['business_days_in_transit']);
                }
            } elseif ($quote_info['estimated_arrival'] !== false) {
                $eta_supplied = true;
                $title .= sprintf(MODULE_SHIPPING_UPSOAUTH_ETA_DATE_TEXT, $quote_info['estimated_arrival']);
            }
        }

        // -----
        // If no ETA supplied above, but the quote's associated with a Saturday
        // delivery, append the generic "Saturday Delivery" text to distinguish
        // this shipping method from its non-Saturday-delivery version/cost.
        //
        if ($eta_supplied === false && $quote_info['is_saturday_delivery'] === true) {
            $title .= MODULE_SHIPPING_UPSOAUTH_ETA_SATURDAY;
            $type .= '-saturday';
        }

        return [
            'id' => $type,
            'title' => $title,
            'cost' => ($handling_fee_multiplier * $cost) + $handling_fee_adder,
        ];
    }

    protected function getUnitWeight(): string
    {
        return $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_UNIT_WEIGHT');
    }
    public function getWeightInfo(): string
    {
        global $shipping_num_boxes, $shipping_weight;

        $weight_info = '';
        if ((strpos($this->getTransitWeightDisplayOptions(), 'weight') !== false)) {
            $weight_info = ' (' . $shipping_num_boxes . ($shipping_num_boxes > 1 ? ' pkg(s) x ' : ' pkg x ') . number_format($shipping_weight, 2) . ' ' . strtolower($this->getUnitWeight()) . ' total)';
        }
        return $weight_info;
    }

    // -----
    // "Helper" methods to enable an extended class to provide values different than those
    // configured for the 'base' upsoauth shipping module.
    //
    protected function getPickupMethod(): string
    {
        return $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_PICKUP_METHOD');
    }
    protected function getCustomerClassificationCode(): string
    {
        return $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_CUSTOMER_CLASSIFICATION_CODE');
    }
    protected function getOriginShippingAddress(): array
    {
        return [
            'City' => $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_ORIGIN_CITY'),
            'StateProvinceCode' => $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_ORIGIN_STATEPROV'),
            'PostalCode' => $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_ORIGIN_POSTALCODE'),
            'CountryCode' => $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_ORIGIN_COUNTRY'),
        ];
    }
    protected function getPackageType(): string
    {
        return $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_PACKAGE_TYPE');
    }
    protected function getShipperNumber(): string
    {
        return $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_SHIPPER_NUMBER');
    }
    protected function packagesAreInsured(): bool
    {
        return $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_INSURE') === 'True';
    }
    protected function getWeightUnit(): string
    {
        return $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_UNIT_WEIGHT');
    }
    protected function getServiceTypes(): string
    {
        return $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_TYPES');
    }
    protected function getShippingOrigin(): string 
    {
        return $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_ORIGIN');
    }
    protected function getShippingDaysDelay(): int
    {
        return (int)$this->zenConfig('MODULE_SHIPPING_UPSOAUTH_SHIPPING_DAYS_DELAY');
    }
    protected function getDaysInTransit(object $next_shipment): bool|int
    {
        $days_in_transit = isset($next_shipment->GuaranteedDelivery->BusinessDaysInTransit) ? (int)$next_shipment->GuaranteedDelivery->BusinessDaysInTransit : false;
        if ($days_in_transit !== false) {
            $days_in_transit += $this->getShippingDaysDelay();
        }
        return $days_in_transit;
    }
    protected function saturdayDeliveriesEnabled(): bool
    {
        $include_saturdays = $this->zenConfig('MODULE_SHIPPING_UPSOAUTH_INCLUDE_SATURDAY') === 'true';
        if ($include_saturdays === true && $this->getShippingDaysDelay() !== 0) {
            $include_saturdays = false;
            $this->debugLog('Include Saturdays is overridden by a non-zero "Shipping Delay".');
        }
        return $include_saturdays;
    }
    protected function getShipmentCost(object $next_shipment): string
    {
        if (isset($next_shipment->NegotiatedRateCharges->TotalCharge->MonetaryValue)) {
            $cost = $next_shipment->NegotiatedRateCharges->TotalCharge->MonetaryValue;
        } else {
            $cost = $next_shipment->TotalCharges->MonetaryValue;
        }
        return $cost;
    }

    // -----
    // Uses, if present, or emulates otherwise the zc300+ "zen_config"
    // function.
    //
    // @since upsoauth v1.4.0
    //
    private function zenConfig(string $config_key, mixed $default_value = null): mixed
    {
        static $zen_config_present;
        if (!isset($zen_config_present)) {
            $zen_config_present = function_exists('zen_config');
        }

        if ($zen_config_present) {
            return zen_config($config_key, $default_value);
        }

        if (defined($config_key)) {
            return constant($config_key);
        }

        return ($default_value !== null) ? $default_value : null;
    }

    protected function debugLog(string $message, bool $include_spacer = false): void
    {
        if ($this->debug === true) {
            $spacer = ($include_spacer === false) ? '' : "------------------------------------------\n";
            error_log($spacer . date('Y-m-d H:i:s') . ': ' . $message . "\n", 3, $this->logfile);
        }
    }
}
