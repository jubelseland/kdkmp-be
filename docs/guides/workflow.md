# 📋 Panduan Workflow Development - Membuat Fitur Baru

Panduan lengkap untuk membuat fitur baru dari awal hingga merge ke production.

---

## 🚀 Quick Start

### 1. Sebelum Mulai Development

**Update local repository:**

```bash
# Kembali ke branch main
git checkout main

# Pull perubahan terbaru
git pull origin main

# Pastikan dependencies up-to-date
composer install
npm install
```

**Cek status repository:**

```bash
git status
# Pastikan tidak ada perubahan yang belum di-commit
```

---

## 📝 Step-by-Step: Membuat Fitur Baru

### Step 1: Buat Branch Baru

**Buat branch dari main dengan naming convention:**

```bash
# Feature baru
git checkout -b feature/nama-fitur

# Bug fix
git checkout -b fix/deskripsi-bug

# Hotfix
git checkout -b hotfix/deskripsi-urgent
```

**Naming Convention:**

-   `feature/` - Fitur baru (contoh: `feature/cart-api`)
-   `fix/` - Perbaikan bug (contoh: `fix/login-error`)
-   `hotfix/` - Perbaikan urgent production (contoh: `hotfix/security-patch`)
-   `docs/` - Update dokumentasi (contoh: `docs/api-readme`)
-   `refactor/` - Refactoring code (contoh: `refactor/user-service`)

---

### Step 2: Development

**Selama development, commit secara berkala:**

```bash
# Stage perubahan
git add .

# Commit dengan message yang deskriptif
git commit -m "feat(api): add cart item validation"

# Atau dengan detail lebih lengkap
git commit -m "feat(api): add cart item validation" -m "- Add quantity validation" -m "- Add stock checking" -m "- Return proper error messages"
```

**Commit Message Format:**

```
<type>(<scope>): <subject>

<body>

<footer>
```

**Types:**

-   `feat` - Fitur baru
-   `fix` - Perbaikan bug
-   `docs` - Dokumentasi
-   `style` - Formatting (tidak mengubah logic)
-   `refactor` - Refactoring
-   `test` - Test
-   `chore` - Maintenance

**Contoh:**

```bash
# Good
git commit -m "feat(cart): add item to cart"
git commit -m "fix(auth): resolve login token issue"
git commit -m "docs(api): update authentication documentation"

# Bad
git commit -m "update"
git commit -m "fix bug"
git commit -m "changes"
```

---

### Step 3: Self-Review & Testing

**Sebelum push, pastikan:**

1. **Code Quality:**

    ```bash
    # Run linter
    vendor/bin/pint

    # Run tests
    php artisan test
    ```

2. **Manual Testing:**

    - Test fitur yang dibuat
    - Test edge cases
    - Test error handling

3. **Checklist:**
    - [ ] Code sudah di-review sendiri
    - [ ] Tidak ada linter errors
    - [ ] Test sudah dijalankan dan passing
    - [ ] Dokumentasi sudah diupdate (jika perlu)
    - [ ] Migration file sudah dibuat (jika ada perubahan database)
    - [ ] `.env.example` sudah diupdate (jika ada config baru)
    - [ ] Tidak ada `console.log` atau `dd()` yang tertinggal
    - [ ] Tidak ada commented code yang tidak perlu

---

### Step 4: Push ke Remote Repository

```bash
# Push branch ke remote
git push -u origin feature/nama-fitur

# Jika sudah pernah push sebelumnya
git push origin feature/nama-fitur
```

---

### Step 5: Buat Pull Request

**Via GitHub Web Interface:**

1. Buka repository di GitHub
2. Akan muncul banner "feature/nama-fitur had recent pushes"
3. Klik "Compare & pull request"

**Atau langsung via link:**

```
https://github.com/username/repo/pull/new/feature/nama-fitur
```

**Isi PR dengan detail:**

**Title:**

```
feat(api): Add cart management API
```

**Description:**

```markdown
## Description

Menambahkan API untuk management cart dengan fitur add, update, dan delete item.

## Type of Change

-   [x] New feature
-   [ ] Bug fix
-   [ ] Breaking change
-   [ ] Documentation update

## Changes Made

-   ✅ Add `CartController.php` dengan CRUD operations
-   ✅ Add validation untuk quantity dan stock
-   ✅ Add cart routes di `routes/api.php`
-   ✅ Update API documentation

## Testing

-   [x] Manual testing dilakukan
-   [x] API endpoints sudah ditest
-   [x] Error handling sudah ditest
-   [x] Unit tests sudah dibuat (jika ada)

## Migration

-   [ ] Migration file dibuat (jika ada perubahan database)
-   [ ] Migration sudah di-test di local

## Related Issues

Closes #123

## Screenshots/Notes

<!-- Tambahkan screenshot atau catatan jika perlu -->
```

---

### Step 6: Code Review

**Setelah PR dibuat:**

1. **Assign Reviewers:**

    - Pilih 1-2 team member untuk review
    - Tag mereka di PR description

2. **Tunggu Review:**

    - Reviewer akan memberikan feedback
    - Diskusikan perubahan jika perlu

3. **Address Review Comments:**

    ```bash
    # Setelah fix, commit lagi
    git add .
    git commit -m "fix: address review comments"
    git push origin feature/nama-fitur
    ```

4. **CI/CD Checks:**
    - Pastikan semua checks passing (tests, linter)
    - Jika ada error, fix terlebih dahulu

---

### Step 7: Merge ke Main

**Setelah approved:**

1. **Merge PR:**

    - Pilih "Merge pull request"
    - Pilih merge type (squash, merge, atau rebase)
    - Klik "Confirm merge"

2. **Delete Branch:**

    - GitHub biasanya menawarkan untuk delete branch
    - Atau delete manual di branch settings

3. **Update Local:**

    ```bash
    # Kembali ke main
    git checkout main

    # Pull perubahan terbaru
    git pull origin main

    # Hapus branch local (optional)
    git branch -d feature/nama-fitur
    ```

---

## 🔧 Best Practices

### 1. Branch Strategy

**Branch Structure:**

```
main          → Production-ready code
├── develop   → Development branch (optional)
├── feature/* → Feature branches
├── fix/*     → Bug fix branches
└── hotfix/*  → Hotfix branches
```

### 2. Commit Best Practices

**DO:**

-   ✅ Commit dengan message yang jelas dan deskriptif
-   ✅ Commit secara berkala (jangan tunggu sampai besar)
-   ✅ Satu commit untuk satu logical change
-   ✅ Gunakan conventional commit format

**DON'T:**

-   ❌ Commit dengan message yang tidak jelas ("update", "fix")
-   ❌ Commit terlalu besar (sulit di-review)
-   ❌ Commit file yang tidak perlu (.env, vendor, node_modules)
-   ❌ Commit langsung ke main/master

### 3. PR Best Practices

**DO:**

-   ✅ Buat PR yang kecil dan focused (lebih mudah di-review)
-   ✅ Sertakan deskripsi yang jelas
-   ✅ Update dokumentasi jika perlu
-   ✅ Pastikan semua checks passing sebelum minta review

**DON'T:**

-   ❌ Buat PR yang terlalu besar
-   ❌ Merge PR sendiri tanpa review (kecuali urgent)
-   ❌ Skip testing
-   ❌ Push langsung ke main

### 4. Code Quality

**Before Commit:**

```bash
# Run linter
vendor/bin/pint

# Run tests
php artisan test

# Check untuk console.log atau dd()
# Pastikan sudah dihapus sebelum commit
```

### 5. Database Migration

**Jika ada perubahan database:**

```bash
# Buat migration
php artisan make:migration create_table_name

# Edit migration file
# Run migration di local
php artisan migrate

# Test migration
php artisan migrate:fresh --seed
```

**Migration Best Practices:**

-   ✅ Test migration di local dulu
-   ✅ Jangan edit migration yang sudah di-commit
-   ✅ Buat migration baru untuk perubahan
-   ✅ Tambahkan conditional check untuk SQLite jika menggunakan `MODIFY` atau `ENUM`

---

## 🐛 Troubleshooting

### Conflict dengan Main Branch

```bash
# Update branch dari main
git checkout feature/nama-fitur
git fetch origin
git rebase origin/main

# Resolve conflicts jika ada
# Setelah resolve:
git add .
git rebase --continue

# Push (force push jika sudah pernah push)
git push origin feature/nama-fitur --force-with-lease
```

### Test Gagal di CI/CD

1. **Run test di local:**

    ```bash
    php artisan test
    ```

2. **Check error:**

    - Pastikan migration compatibility dengan SQLite
    - Pastikan tidak ada hardcoded path atau config
    - Pastikan semua dependencies terinstall

3. **Fix dan commit:**
    ```bash
    git add .
    git commit -m "fix: resolve test failures"
    git push origin feature/nama-fitur
    ```

### Linter Error

```bash
# Run linter
vendor/bin/pint

# Auto-fix jika bisa
vendor/bin/pint --test

# Commit perubahan
git add .
git commit -m "style: fix code style issues"
```

---

## 📚 Checklist Lengkap

### Sebelum Development

-   [ ] Update local repository (`git pull origin main`)
-   [ ] Buat branch baru dari main
-   [ ] Pastikan dependencies up-to-date

### During Development

-   [ ] Commit secara berkala dengan message yang jelas
-   [ ] Test fitur yang dibuat
-   [ ] Update dokumentasi jika perlu

### Sebelum Push

-   [ ] Run linter (`vendor/bin/pint`)
-   [ ] Run tests (`php artisan test`)
-   [ ] Manual testing
-   [ ] Hapus `console.log` atau `dd()`
-   [ ] Hapus commented code
-   [ ] Update dokumentasi

### Sebelum PR

-   [ ] Self-review code
-   [ ] Pastikan semua tests passing
-   [ ] Pastikan tidak ada linter errors
-   [ ] Update PR description dengan detail

### Setelah PR Approved

-   [ ] Merge PR
-   [ ] Delete branch
-   [ ] Update local repository

---

## 🎯 Quick Reference

### Workflow Command Cheat Sheet

```bash
# 1. Update & Create Branch
git checkout main
git pull origin main
git checkout -b feature/nama-fitur

# 2. Development
git add .
git commit -m "feat: deskripsi perubahan"
git push -u origin feature/nama-fitur

# 3. After Review
git add .
git commit -m "fix: address review comments"
git push origin feature/nama-fitur

# 4. After Merge
git checkout main
git pull origin main
git branch -d feature/nama-fitur
```

---

## 📞 Need Help?

Jika ada pertanyaan atau masalah:

1. Check dokumentasi ini
2. Cek GitHub Issues
3. Tanya team member
4. Review PR yang sudah ada sebagai referensi

---

**Last Updated:** November 2024  
**Version:** 1.0.0
