# Action-First Monitoring Dashboard Design

## Overview
This document outlines the redesign of the Admin Monitoring Dashboard for the SIMUTU application. The goal is to transition from a "view-all" reporting paradigm to an "Exception-Based Management" (Action-First) paradigm, significantly reducing the Admin's time-to-action and cognitive load.

## Architecture & Layout

The redesign introduces a "Command Center" layout with the following key sections:

### 1. Action-Driven KPI Cards (Top Section)
Replaces the flat, non-actionable stats row with 4 prioritized, clickable KPI cards:
- **Kepatuhan RS (Bulan Ini):** High-level aggregate compliance percentage with a trend indicator.
- **Belum Lapor Hari Ini (Actionable):** High-priority red card showing the number of units that haven't reported. Clicking filters the grid.
- **Kosong > 3 Hari (Actionable):** Warning yellow card indicating systemic issues. Clicking filters the grid.
- **Grace Period Aktif (Actionable):** Informational blue card.

### 2. Global Sticky Filter Bar
Moved from inside the table card to a sticky position below the KPIs:
- **Smart Search:** Searches both Unit names and Indicator names.
- **Period Filter:** Month/Year selection.
- **Quick Status Tabs:** "Perlu Perhatian" (Default), "Semua", "Lengkap".

### 3. Exception-Based Data Grid (Main Area)
- **Default View:** Only shows data that needs attention ("Perlu Perhatian").
- **Information Density:** Compact padding, typical of enterprise data grids, allowing more rows to be visible without scrolling.
- **Zero-Click Context (Sparklines):** Each row includes a mini 7-day sparkline/heatmap to show recent trends without needing to navigate to the detail page.
- **Inline Actions:** "Kirim Reminder WA" button on each row with a tooltip showing the last reminder sent date.

### 4. Bulk Action Bar
- **Checkboxes:** Added to each row in the Data Grid.
- **Floating Action Bar:** Appears when one or more rows are selected, offering actions like "Kirim Pengingat Massal".

## Components

### Sparkline Component
A minimal SVG or HTML-based mini-chart injected into the Data Grid rows. It visualizes the compliance status of the last 7 days (e.g., green dot for filled, red dot/dash for missed).

### KPI Card Component
Interactive cards with distinct visual states (hover, focus) that act as quick filters for the main Data Grid.

## Data Flow
The UI relies on the existing `UNITS` data structure in the prototype, but the rendering logic is updated to default to a filtered view based on the selected KPI card or the default "Perlu Perhatian" tab.

## Target Metrics
- **Time-to-Action:** Expected reduction of 80% (from ~7 clicks + visual scanning to 4 clicks).
- **Zero-Click Context:** 100% reduction in clicks required to view recent trend history per unit.
- **Information Density:** 60% increase in visible rows per screen due to compact data grid styling.