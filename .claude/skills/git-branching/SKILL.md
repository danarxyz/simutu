---
name: git-branching
description: Use when creating branches, switching branches, starting new features or fixes, creating PRs, or doing any git workflow in SIMUTU. Covers GitFlow Lite branching strategy, worktree setup, and GitHub PR flow specific to this project.
---

# Git Branching — SIMUTU

## Strategy: GitFlow Lite

```
main       ← production, always stable, never commit directly
develop    ← integration, PR target for features
feature/*  ← new features (branch from develop)
fix/*      ← bug fixes (branch from develop)
hotfix/*   ← urgent production fix (branch from main → merge to main + develop)
```

## Branch Commands

### Start feature/fix
```bash
git checkout develop
git pull origin develop
git checkout -b feature/nama-fitur   # atau fix/nama-bug
```

### Finish & PR
```bash
git push -u origin feature/nama-fitur
# Buat PR di GitHub: feature/* → develop
```

### Hotfix (dari main)
```bash
git checkout main && git pull
git checkout -b hotfix/nama-fix
# ... fix ...
git push -u origin hotfix/nama-fix
# PR → main, lalu cherry-pick atau merge ke develop
```

## Worktree (kerja paralel tanpa stash)

```bash
# Buat worktree baru untuk branch lain
git worktree add ../simutu-feature feature/nama-fitur

# List worktrees aktif
git worktree list

# Hapus worktree setelah selesai
git worktree remove ../simutu-feature
```

Setiap worktree = folder terpisah, branch terpisah. Bisa buka dua terminal sekaligus tanpa konflik.

## Naming Convention

| Tipe | Format | Contoh |
|------|--------|--------|
| Feature | `feature/nama-fitur` | `feature/dashboard-admin` |
| Fix | `fix/nama-bug` | `fix/grace-period-lock` |
| Hotfix | `hotfix/nama-fix` | `hotfix/input-validation` |

## PR Rules

- `feature/*` → `develop` (wajib PR, jangan direct push)
- `develop` → `main` (wajib PR + review)
- Direct push ke `main` atau `develop` **dilarang**

## Quick Setup develop (jika belum ada)

```bash
git checkout -b develop && git push -u origin develop
```
