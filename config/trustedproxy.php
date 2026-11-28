<?php

return [
    /**
     * Proxy tepercaya untuk header X-Forwarded-*.
     *
     * '*' = percayai IP pemanggil (server GitLab di belakang Traefik/Swarm).
     * Daftar dipisah koma (IP/CIDR), mis. "172.16.0.0/12" untuk staging VPS di belakang Nginx Proxy Manager.
     */
    'proxies' => env('TRUSTED_PROXIES', '*'),
];
