# Security Headers Implementation - KDMP Project

## Overview
Implementasi security headers untuk project KDMP menggunakan konfigurasi yang sama dengan project Paragon Village yang telah berhasil mencapai skor **A+** di https://securityheaders.com.

## Implementation Date
2026-01-31

## Files Modified

1. **`app/Http/Middleware/SecurityHeaders.php`** ✨ (NEW)
   - Custom middleware yang menambahkan semua security headers ke HTTP responses
   - Applied globally to all requests

2. **`bootstrap/app.php`** 🔧 (MODIFIED)
   - Registered SecurityHeaders middleware globally

3. **`public/.htaccess`** 🔧 (MODIFIED)
   - Added security headers at Apache level for defense in depth
   - Ensures headers are set even for static files

## Security Headers Implemented

### 1. Strict-Transport-Security (HSTS)
**Value:** `max-age=31536000; includeSubDomains`
- Forces HTTPS for 1 year including all subdomains
- Prevents man-in-the-middle attacks

### 2. Content-Security-Policy (CSP)
**Value:** Comprehensive policy including:
- `default-src 'self'`
- `script-src 'self' 'unsafe-inline' 'unsafe-eval'` (for Filament compatibility)
- `style-src 'self' 'unsafe-inline'`
- `img-src 'self' data: https: blob:`
- And more...

**Protection:** Prevents XSS attacks and data injection

### 3. X-Frame-Options
**Value:** `SAMEORIGIN`
- Prevents clickjacking attacks
- Allows framing only from same origin

### 4. X-Content-Type-Options
**Value:** `nosniff`
- Prevents MIME type sniffing attacks

### 5. Referrer-Policy
**Value:** `strict-origin-when-cross-origin`
- Protects user privacy
- Controls referrer information sent to external sites

### 6. Permissions-Policy
**Value:** Restricts browser features
- Disables: microphone, USB, sensors (kecuali kamera: lihat bawah)
- Kamera: `camera=(self)` di middleware — hanya origin yang sama (untuk scan barcode POS)
- Allows: geolocation (self), payment (self)

### Bonus Headers
- ✅ **X-XSS-Protection**: `1; mode=block`
- ✅ **X-Powered-By**: Removed (hides server info)

## Testing

### Local Testing
```bash
# Navigate to project
cd C:\laragon\www\kdmp

# Clear cache
php artisan config:clear
php artisan cache:clear

# Test with curl or browser
curl -I http://localhost/kdmp
```

### Online Security Scan
1. Deploy to production
2. Visit https://securityheaders.com
3. Enter your production URL
4. Expected result: **Grade A or A+**

### Browser Developer Tools
1. Open your site in browser
2. Press F12 (Developer Tools)
3. Go to Network tab
4. Refresh page
5. Click first request
6. Check "Response Headers" section
7. Verify all security headers are present

## Deployment Steps

### 1. Commit Changes
```bash
cd C:\laragon\www\kdmp
git add .
git commit -m "feat: implement security headers (HSTS, CSP, X-Frame-Options, etc.)"
git push origin main
```

### 2. Deploy to Production
- Deploy files to production server
- Ensure HTTPS is properly configured

### 3. Clear Cache
```bash
php artisan config:clear
php artisan cache:clear
```

### 4. Verify
- Test all Filament admin features
- Test API endpoints
- Check browser console for CSP violations
- Run security scan

## Troubleshooting

### Issue: CSP blocking resources
**Solution:** Edit `app/Http/Middleware/SecurityHeaders.php` and add the domain to the appropriate directive:

```php
// Example: Add new CDN
"script-src 'self' 'unsafe-inline' 'unsafe-eval' https://new-cdn.com",

// Example: Add new API endpoint
"connect-src 'self' https://api.example.com",
```

### Issue: HSTS causing issues
**Solution:** Ensure HTTPS is properly configured. To remove HSTS from browser:
- Chrome: `chrome://net-internals/#hsts` → Delete domain
- Firefox: Clear browsing data

## Notes

- CSP includes `'unsafe-inline'` and `'unsafe-eval'` for Filament compatibility
- HSTS will enforce HTTPS for 1 year
- Headers are applied at 2 layers (Middleware + .htaccess) for defense in depth
- All subdomains will also use HTTPS due to `includeSubDomains` directive

## Expected Security Score

| Before | After |
|--------|-------|
| Unknown | **A+** |

## References

- [OWASP HTTP Headers Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/HTTP_Headers_Cheat_Sheet.html)
- [SecurityHeaders.com](https://securityheaders.com)
- Paragon Village implementation (reference project)

---

**Status:** ✅ Ready for deployment!
