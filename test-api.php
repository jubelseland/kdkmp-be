<?php

/**
 * Script API
 * Tests API endpoints
 * Prasadev
 */

$baseUrl = 'http://127.0.0.1:8000/api';
$results = [];

function testEndpoint($name, $method, $url, $headers = [], $data = null) {
    $ch = curl_init();
    
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    
    if ($data && in_array($method, ['POST', 'PUT'])) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    }
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $body = substr($response, $headerSize);
    
    curl_close($ch);
    
    return [
        'name' => $name,
        'method' => $method,
        'url' => $url,
        'status' => $httpCode,
        'success' => $httpCode >= 200 && $httpCode < 300,
        'body' => json_decode($body, true) ?? $body
    ];
}

echo "🧪 TESTING API ENDPOINTS AFTER REFACTORING\n";
echo str_repeat("=", 80) . "\n\n";

// Test 1: Public Endpoints (No Auth Required)
echo "📋 TEST GROUP 1: PUBLIC ENDPOINTS\n";
echo str_repeat("-", 80) . "\n";

$tests = [
    // Auth endpoints - Public
    testEndpoint(
        'Get Provinces',
        'GET',
        $baseUrl . '/auth/provinces',
        ['Accept: application/json']
    ),
    testEndpoint(
        'Get Regencies (with province_id)',
        'GET',
        $baseUrl . '/auth/regencies?province_id=1',
        ['Accept: application/json']
    ),
    testEndpoint(
        'Get Districts (with regency_id)',
        'GET',
        $baseUrl . '/auth/districts?regency_id=1',
        ['Accept: application/json']
    ),
    testEndpoint(
        'Get Villages (with district_id)',
        'GET',
        $baseUrl . '/auth/villages?district_id=1',
        ['Accept: application/json']
    ),
    testEndpoint(
        'Get Cooperatives (with village_id)',
        'GET',
        $baseUrl . '/auth/cooperatives?village_id=1',
        ['Accept: application/json']
    ),
];

foreach ($tests as $test) {
    $status = $test['success'] ? '✅ PASS' : '❌ FAIL';
    echo sprintf(
        "%s [%d] %s - %s\n",
        $status,
        $test['status'],
        $test['method'],
        $test['name']
    );
    
    if (!$test['success']) {
        echo "   Error: " . json_encode($test['body']) . "\n";
    }
}

echo "\n";
echo "📋 TEST GROUP 2: PROTECTED ENDPOINTS (Should return 401 Unauthorized)\n";
echo str_repeat("-", 80) . "\n";

$protectedTests = [
    // Saving endpoints
    testEndpoint(
        'Get Savings Accounts',
        'GET',
        $baseUrl . '/savings/accounts',
        ['Accept: application/json']
    ),
    testEndpoint(
        'Get Savings Total Balance',
        'GET',
        $baseUrl . '/savings/total-balance',
        ['Accept: application/json']
    ),

    // Loan endpoints
    testEndpoint(
        'Get Loans',
        'GET',
        $baseUrl . '/loans',
        ['Accept: application/json']
    ),
    testEndpoint(
        'Get Loan Types (Protected)',
        'GET',
        $baseUrl . '/loan-types',
        ['Accept: application/json']
    ),

    // Order endpoints
    testEndpoint(
        'Get Orders',
        'GET',
        $baseUrl . '/orders',
        ['Accept: application/json']
    ),
    testEndpoint(
        'Get Cart',
        'GET',
        $baseUrl . '/cart',
        ['Accept: application/json']
    ),

    // Store endpoints (Protected)
    testEndpoint(
        'Get Stores (Protected)',
        'GET',
        $baseUrl . '/stores',
        ['Accept: application/json']
    ),
    testEndpoint(
        'Get Products (Protected)',
        'GET',
        $baseUrl . '/products',
        ['Accept: application/json']
    ),
    testEndpoint(
        'Get Categories (Protected)',
        'GET',
        $baseUrl . '/categories',
        ['Accept: application/json']
    ),

    // Member endpoints
    testEndpoint(
        'Get Notifications',
        'GET',
        $baseUrl . '/notifications',
        ['Accept: application/json']
    ),
    testEndpoint(
        'Get Payment Methods',
        'GET',
        $baseUrl . '/payment-methods',
        ['Accept: application/json']
    ),
    testEndpoint(
        'Get Member Bank Accounts',
        'GET',
        $baseUrl . '/member-bank-accounts',
        ['Accept: application/json']
    ),
];

foreach ($protectedTests as $test) {
    // For protected endpoints, 401 is expected (success)
    $expected401 = $test['status'] == 401;
    $status = $expected401 ? '✅ PASS' : '❌ FAIL';
    echo sprintf(
        "%s [%d] %s - %s %s\n",
        $status,
        $test['status'],
        $test['method'],
        $test['name'],
        $expected401 ? '(Correctly requires auth)' : '(Unexpected status)'
    );
}

echo "\n";
echo "📋 TEST GROUP 3: AUTHENTICATION\n";
echo str_repeat("-", 80) . "\n";

// Test Login
$loginTest = testEndpoint(
    'Login',
    'POST',
    $baseUrl . '/auth/login',
    [
        'Accept: application/json',
        'Content-Type: application/json'
    ],
    [
        'email' => 'superadmin@kdmp.co.id',
        'password' => 'password'
    ]
);

if ($loginTest['success'] && isset($loginTest['body']['data']['access_token'])) {
    $token = $loginTest['body']['data']['access_token'];
    echo "✅ PASS [200] POST - Login (Token obtained)\n";

    echo "\n";
    echo "📋 TEST GROUP 4: AUTHENTICATED ENDPOINTS\n";
    echo str_repeat("-", 80) . "\n";

    $authHeaders = [
        'Accept: application/json',
        'Authorization: Bearer ' . $token
    ];

    $authenticatedTests = [
        // Auth - Profile
        testEndpoint(
            'Get Profile',
            'GET',
            $baseUrl . '/auth/profile',
            $authHeaders
        ),

        // Saving endpoints
        testEndpoint(
            'Get Savings Accounts (Authenticated)',
            'GET',
            $baseUrl . '/savings/accounts',
            $authHeaders
        ),
        testEndpoint(
            'Get Savings Total Balance (Authenticated)',
            'GET',
            $baseUrl . '/savings/total-balance',
            $authHeaders
        ),
        testEndpoint(
            'Get Savings Transactions (Authenticated)',
            'GET',
            $baseUrl . '/savings/transactions',
            $authHeaders
        ),

        // Loan endpoints
        testEndpoint(
            'Get Loans (Authenticated)',
            'GET',
            $baseUrl . '/loans',
            $authHeaders
        ),
        testEndpoint(
            'Get Loan Types (Authenticated)',
            'GET',
            $baseUrl . '/loan-types',
            $authHeaders
        ),

        // Order endpoints
        testEndpoint(
            'Get Orders (Authenticated)',
            'GET',
            $baseUrl . '/orders',
            $authHeaders
        ),
        testEndpoint(
            'Get Cart (Authenticated)',
            'GET',
            $baseUrl . '/cart',
            $authHeaders
        ),

        // Store endpoints
        testEndpoint(
            'Get Stores (Authenticated)',
            'GET',
            $baseUrl . '/stores',
            $authHeaders
        ),
        testEndpoint(
            'Get Products (Authenticated)',
            'GET',
            $baseUrl . '/products',
            $authHeaders
        ),
        testEndpoint(
            'Get Categories (Authenticated)',
            'GET',
            $baseUrl . '/categories',
            $authHeaders
        ),

        // Member endpoints
        testEndpoint(
            'Get Notifications (Authenticated)',
            'GET',
            $baseUrl . '/notifications',
            $authHeaders
        ),
        testEndpoint(
            'Get Payment Methods (Authenticated)',
            'GET',
            $baseUrl . '/payment-methods',
            $authHeaders
        ),
        testEndpoint(
            'Get Member Bank Accounts (Authenticated)',
            'GET',
            $baseUrl . '/member-bank-accounts',
            $authHeaders
        ),
    ];

    foreach ($authenticatedTests as $test) {
        $status = $test['success'] ? '✅ PASS' : '❌ FAIL';
        echo sprintf(
            "%s [%d] %s - %s\n",
            $status,
            $test['status'],
            $test['method'],
            $test['name']
        );

        if (!$test['success']) {
            echo "   Error: " . json_encode($test['body']) . "\n";
        }
    }
} else {
    echo "❌ FAIL [" . $loginTest['status'] . "] POST - Login\n";
    echo "   Error: Could not obtain authentication token\n";
    if (isset($loginTest['body'])) {
        echo "   Response: " . json_encode($loginTest['body']) . "\n";
    }
}

echo "\n";
echo str_repeat("=", 80) . "\n";
echo "✅ API TESTING COMPLETE!\n";

