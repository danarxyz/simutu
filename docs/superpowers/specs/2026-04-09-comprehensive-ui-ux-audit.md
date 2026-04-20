# UI/UX Comprehensive Audit & Review (Superpowers)
**Date:** 2026-04-09
**Context:** Sistem Indikator Mutu (SIMUTU) Rumah Sakit Prima Medika
**Reviewer:** Gemini Superpowers (Code-Reviewer Agent)

## 1. Executive Summary

This document contains a comprehensive review of the SIMUTU HTML prototypes. The evaluation is based on the PRD, UX Research guidelines, and established enterprise design patterns (Material Design/Tailwind UI). The goal is to provide critical feedback, identify missing states, and suggest actionable UI/UX improvements before the backend integration begins.

## 2. Plan Alignment Analysis

Overall, the prototype strongly aligns with the PRD and ADR decisions (e.g., using Tailwind, desktop-first for Admin, and mobile-first approach for Unit RS). 

**Key Successes:**
- **N=0, D=0 Exception (ADR-011):** Successfully implemented in `form-input-harian.html` via the "Tidak Ada Pasien" segmented control, which disables inputs and changes the summary state to excluded.
- **Monitoring Table Categories:** `monitoring.html` correctly groups and categorizes "Tidak Ada Pasien" separate from "Belum" and "Lengkap".
- **Dashboard Consistency:** The Admin dashboard (`dashboard.html`) effectively incorporates the requested onboarding checklist and KPI cards.

## 3. Code Quality & UI Assessment

### A. Unit RS - Form Input Harian (`form-input-harian.html`)
- **Improvisation:** The Segmented Control (Ada Pasien / Tidak Ada) is excellent for mobile tap targets. The bottom confirmation sheet properly summarizes the N/D values.
- **Critique & Improvement:**
  - **Validation Logic Flaw:** In `validateInput()`, the logic checks `if (d === 0 && n > 0)`. However, if the user leaves the input blank, `parseInt` returns `NaN`, triggering a generic "Harap isi kedua bidang angka". The error shake animation is a nice touch, but we need real-time numeric constraints (e.g., preventing typing letters or negative numbers).
  - **Suggestion:** Add `inputmode="numeric" pattern="[0-9]*"` to the `<input type="number">` fields to force the numeric keypad on mobile devices iOS/Android.

### B. Admin - Monitoring Pengisian (`monitoring.html`)
- **Improvisation:** The table design with sticky headers and distinct status badges is very clear. The WhatsApp modal integration is a direct solution to the "Hubungi Admin" requirement.
- **Critique & Improvement:**
  - **Filter Tabs Interaction:** The filter tabs (`Semua`, `Belum`, `Sebagian`) use JavaScript to rebuild the DOM table (`tbody.innerHTML`). In a real Laravel Livewire app, this will be handled server-side. The HTML prototype shouldn't over-engineer DOM manipulation.
  - **Visual Hierarchy:** The action buttons ("Detail" and "WA") inside the table rows feel slightly cramped. 
  - **Suggestion:** Use icon-only buttons with tooltips for row actions to save horizontal space, especially since table rows might grow with more columns in the future.

### C. Admin - Laporan RS (`laporan-rs.html`)
- **Critique & Improvement:**
  - The filter bar uses standard `<select>` elements which look fine on macOS but vary wildly on Windows.
  - **Suggestion:** Consider using a custom Select component (like Filament's native select or Select2/Choices.js styling) for a consistent enterprise look.
  - The table lacks a visual indicator for sorting. The PRD states sorting should be default A-Z.
  - **Replacement Suggestion:** Add subtle `↑`/`↓` sort icons to the table headers in the prototype to indicate to developers that these columns should be sortable.

### D. Admin - Kamus Wizard (`kamus-wizard-1.html`)
- **Critique & Improvement:**
  - The stepper UI is clear, but the "Locked" steps (`wiz-locked`) at the bottom take up vertical space that pushes the "Next" button down.
  - **Suggestion:** Hide the locked steps content entirely or move the stepper horizontally across the top (which is already done partially) and remove the vertical "Locked" blocks to keep the form compact and above the fold.
  - The `form-radio-group` for "Jenis Indikator" is implemented with custom JS. Ensure this maps 1:1 with Filament's radio group structure.

## 4. Missing States & Heuristic Deviations

1. **Empty States:** The prototypes currently assume the "happy path" with data populated. We need dedicated HTML files or hidden blocks for:
   - Dashboard Empty State (No indicators mapped to unit).
   - Laporan Empty State (No data for selected period).
2. **Skeleton Loading:** As per design guidelines, data loading should use skeleton pulses. None of the prototypes currently demonstrate the skeleton loading UI.
3. **Session Timeout Warning:** Mentioned in the UX principles (ADR-003), but no modal or UI component exists for it in the prototype.

## 5. Actionable Recommendations

### Critical (Must Fix)
1. **Mobile Keypad Optimization:** Update all `type="number"` inputs in `unit-rs` to include `inputmode="numeric"` to ensure the correct virtual keyboard appears for unit staff.
2. **Form Accessibility:** Add proper `<label for="...">` associations across all inputs. Currently, many labels do not have an `id` binding to their respective inputs.

### Important (Should Fix)
3. **Skeleton Loaders:** Create a `components/skeleton.html` snippet or add a hidden skeleton state to `dashboard.html` and `monitoring.html` to guide the backend implementation.
4. **Toast Z-Index:** In `monitoring.html`, ensure the Toast notification `z-index` is strictly higher than any open modals to prevent notifications from appearing *behind* the backdrop.

### Suggestions (Nice to have)
5. **Dark Mode Preparation:** Though the `tailwind.config` mentions `darkMode: "class"`, all hardcoded colors use specific hex values (e.g., `text-[#111827]`). If dark mode is a future requirement, these should be replaced with Tailwind semantic tokens (e.g., `text-slate-900 dark:text-slate-100`).
6. **Print Stylesheet:** `laporan-rs.html` has a "Cetak" button, but lacks a `@media print` CSS block to hide the sidebar, header, and filter controls during printing. Add a `.print:hidden` class to these elements.

---
*End of Review*