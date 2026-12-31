<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Mega_Dispatch_WC_API
{
    private string $base_url;
    private string $api_key;

    public function __construct(?array $settings = null)
    {
        $settings = $settings ?? get_option('mega_dispatch_wc_settings', []);
        $environment = ($settings['environment'] ?? 'sandbox') === 'production' ? 'production' : 'sandbox';
        $this->base_url = $environment === 'production'
            ? 'https://api.megadispatch.com.ng/api/v1'
            : 'https://sandbox-api.megadispatch.com.ng/api/v1';
        $this->api_key = trim((string) ($settings['api_key'] ?? ''));
    }

    public function is_configured(): bool
    {
        return $this->api_key !== '';
    }

    public function get_vehicle_types(): array
    {
        $cached = get_transient('mega_dispatch_wc_vehicle_types');
        if (is_array($cached)) {
            return $cached;
        }

        $response = $this->request('GET', '/business/vehicle-types');
        $items = $response['data'] ?? [];
        if (!is_array($items)) {
            return [];
        }

        $vehicles = [];
        foreach ($items as $item) {
            if (!empty($item['id']) && !empty($item['name'])) {
                $vehicles[(string) $item['id']] = sanitize_text_field((string) $item['name']);
            }
        }
        set_transient('mega_dispatch_wc_vehicle_types', $vehicles, 5 * MINUTE_IN_SECONDS);
        return $vehicles;
    }

    public function create_quote(array $payload): array
    {
        return $this->request('POST', '/business/quotes', $payload);
    }

    public function create_multi_stop_quote(array $payload): array
    {
        return $this->request('POST', '/business/quotes/multi-stop', $payload);
    }

    public function create_delivery(array $payload, string $idempotency_key): array
    {
        return $this->request('POST', '/business/deliveries', $payload, [
            'Idempotency-Key' => $idempotency_key,
        ]);
    }

    public function list_webhooks(): array
    {
        $response = $this->request('GET', '/business/webhooks');
        $items = $response['data'] ?? [];
        return is_array($items) ? $items : [];
    }

    public function create_webhook(string $url, array $events): array
    {
        return $this->request('POST', '/business/webhooks', [
            'url' => $url,
            'events' => array_values(array_unique($events)),
        ]);
    }

    public function update_webhook(string $endpoint_id, array $changes): array
    {
        return $this->request('PATCH', '/business/webhooks/' . rawurlencode($endpoint_id), $changes);
    }

    public function get_public_tracking(string $order_id): array
    {
        return $this->request('POST', '/customer/orders/public-track', [
            'order_id' => $order_id,
        ]);
    }

    private function request(string $method, string $path, ?array $payload = null, array $extra_headers = []): array
    {
        if (!$this->is_configured()) {
            throw new RuntimeException('Mega Dispatch API key is not configured.');
        }

        $args = [
            'method' => $method,
            'timeout' => 25,
            'redirection' => 0,
            'sslverify' => true,
            'headers' => array_merge([
                'Authorization' => 'Bearer ' . $this->api_key,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ], $extra_headers),
        ];
        if ($payload !== null) {
            $args['body'] = wp_json_encode($payload);
        }

        $response = wp_remote_request($this->base_url . $path, $args);
        if (is_wp_error($response)) {
            throw new RuntimeException('Mega Dispatch request failed: ' . esc_html($response->get_error_message()));
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);
        $decoded = json_decode($body, true);

        if ($status < 200 || $status >= 300 || !is_array($decoded)) {
            $message = is_array($decoded)
                ? (string) ($decoded['message'] ?? $decoded['error'] ?? 'Unexpected API response.')
                : 'Mega Dispatch returned an invalid response.';
            throw new RuntimeException(sprintf('Mega Dispatch API error (%s): %s', esc_html((string) $status), esc_html($message)));
        }

        return $decoded;
    }
}
