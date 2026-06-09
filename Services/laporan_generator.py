#!/usr/bin/env python3
"""
Generator laporan TujuhTrio untuk role Manajemen.
Output:
- Excel (.xlsx) dengan template profesional, KPI, tabel, dan grafik.
- PDF (.pdf) dengan ringkasan KPI, grafik, dan tabel top biaya.

Instalasi dependency:
    pip install PyMySQL openpyxl reportlab matplotlib

Contoh pemakaian:
    python laporan_generator.py --format xlsx --output exports/laporan_operasional.xlsx
    python laporan_generator.py --format pdf --output exports/laporan_operasional.pdf
    python laporan_generator.py --format xlsx --start 2026-01-01 --end 2026-12-31 --output exports/laporan_2026.xlsx
"""
from __future__ import annotations

import argparse
import calendar
import math
import os
import re
import sys
import tempfile
from collections import defaultdict
from dataclasses import dataclass
from datetime import date, datetime
from decimal import Decimal
from pathlib import Path
from typing import Any, Dict, Iterable, List, Optional, Tuple


# -----------------------------
# Database utilities
# -----------------------------

def import_mysql_driver():
    """Memakai PyMySQL jika ada, fallback ke mysql-connector-python."""
    try:
        import pymysql  # type: ignore
        return "pymysql", pymysql
    except Exception:
        pass
    try:
        import mysql.connector  # type: ignore
        return "mysql.connector", mysql.connector
    except Exception as exc:
        raise RuntimeError(
            "Install salah satu driver MySQL: pip install PyMySQL atau pip install mysql-connector-python"
        ) from exc


def connect_db(args):
    driver_name, driver = import_mysql_driver()
    if driver_name == "pymysql":
        return driver.connect(
            host=args.host,
            user=args.user,
            password=args.password,
            database=args.database,
            charset="utf8mb4",
            cursorclass=driver.cursors.DictCursor,
            autocommit=True,
        )
    return driver.connect(
        host=args.host,
        user=args.user,
        password=args.password,
        database=args.database,
        autocommit=True,
    )


def fetchall_dict(cursor) -> List[Dict[str, Any]]:
    rows = cursor.fetchall()
    if not rows:
        return []
    if isinstance(rows[0], dict):
        return rows
    cols = [c[0] for c in cursor.description]
    return [dict(zip(cols, row)) for row in rows]


def run_query(cursor, sql: str, params: Tuple[Any, ...] = ()) -> List[Dict[str, Any]]:
    cursor.execute(sql, params)
    return fetchall_dict(cursor)


# -----------------------------
# Data preparation
# -----------------------------

@dataclass
class ReportData:
    rows: List[Dict[str, Any]]
    armada_summary: Dict[str, int]
    driver_summary: Dict[str, int]
    route_names: List[str]
    vehicle_types: List[str]
    month_keys: List[str]
    period_label: str


def parse_date(value: Optional[str]) -> Optional[date]:
    if not value:
        return None
    try:
        return datetime.strptime(value, "%Y-%m-%d").date()
    except ValueError as exc:
        raise ValueError(f"Format tanggal harus YYYY-MM-DD, diterima: {value}") from exc


def normalize_date(value: Any) -> Optional[date]:
    if value is None:
        return None
    if isinstance(value, datetime):
        return value.date()
    if isinstance(value, date):
        return value
    text = str(value).strip()
    if not text:
        return None
    try:
        return datetime.strptime(text[:10], "%Y-%m-%d").date()
    except ValueError:
        return None


def month_key(value: Any) -> Optional[str]:
    d = normalize_date(value)
    return d.strftime("%Y-%m") if d else None


def add_months(year: int, month: int, delta: int) -> Tuple[int, int]:
    idx = year * 12 + (month - 1) + delta
    return idx // 12, idx % 12 + 1


def month_range_ending(end_dt: date, count: int = 4) -> List[str]:
    keys = []
    for i in range(count - 1, -1, -1):
        y, m = add_months(end_dt.year, end_dt.month, -i)
        keys.append(f"{y:04d}-{m:02d}")
    return keys


def month_label(key: str) -> str:
    y, m = key.split("-")
    return f"{calendar.month_abbr[int(m)]} {y}"


def idr(value: Any) -> str:
    number = int(round(float(value or 0)))
    return "Rp {:,}".format(number).replace(",", ".")


def safe_int(value: Any) -> int:
    try:
        return int(float(value or 0))
    except Exception:
        return 0


def safe_float(value: Any) -> float:
    try:
        return float(value or 0)
    except Exception:
        return 0.0


def fetch_report_data(args) -> ReportData:
    start = parse_date(args.start)
    end = parse_date(args.end)

    conn = connect_db(args)
    cursor = conn.cursor()
    try:
        where = []
        params: List[Any] = []
        if start:
            where.append("trip.tanggal >= %s")
            params.append(start.isoformat())
        if end:
            where.append("trip.tanggal <= %s")
            params.append(end.isoformat())
        where_sql = "WHERE " + " AND ".join(where) if where else ""

        rows = run_query(
            cursor,
            f"""
            SELECT
                biaya.id AS biaya_id,
                biaya.trip_id,
                trip.tanggal,
                trip.status AS status_trip,
                armada.id AS armada_id,
                armada.nopol,
                armada.tipe_kendaraan,
                drivers.nama AS nama_driver,
                jalur.id AS jalur_id,
                jalur.nama_jalur,
                jalur.asal,
                jalur.tujuan,
                jalur.jarak,
                bbm.jenis_bbm,
                bbm.harga AS harga_bbm,
                biaya.biaya_ongkir,
                biaya.biaya_bbm,
                biaya.biaya_maintenance,
                biaya.total_biaya,
                biaya.liter_bbm,
                biaya.maintenance_per_km,
                biaya.calculated_at
            FROM biaya
            LEFT JOIN trip ON biaya.trip_id = trip.id
            LEFT JOIN armada ON trip.armada_id = armada.id
            LEFT JOIN drivers ON trip.driver_id = drivers.id
            LEFT JOIN jalur ON trip.jalur_id = jalur.id
            LEFT JOIN bbm ON biaya.bbm_id = bbm.id
            {where_sql}
            ORDER BY trip.tanggal ASC, biaya.id ASC
            """,
            tuple(params),
        )

        armada_rows = run_query(
            cursor,
            """
            SELECT status_terkini, COUNT(*) AS total
            FROM armada
            GROUP BY status_terkini
            """,
        )
        driver_rows = run_query(
            cursor,
            """
            SELECT status, COUNT(*) AS total
            FROM drivers
            GROUP BY status
            """,
        )
        route_rows = run_query(cursor, "SELECT nama_jalur FROM jalur ORDER BY id ASC")
        vehicle_rows = run_query(cursor, "SELECT DISTINCT tipe_kendaraan FROM armada WHERE tipe_kendaraan <> '' ORDER BY tipe_kendaraan ASC")
    finally:
        cursor.close()
        conn.close()

    available_dates = [normalize_date(r.get("tanggal")) for r in rows if normalize_date(r.get("tanggal"))]
    if end:
        end_dt = end
    elif available_dates:
        end_dt = max(available_dates)
    else:
        end_dt = date.today()

    # Dashboard meniru contoh 4 bulan; jika periode data lebih panjang, tetap pakai bulan aktual yang ada.
    if start and end:
        keys = []
        y, m = start.year, start.month
        while (y, m) <= (end.year, end.month):
            keys.append(f"{y:04d}-{m:02d}")
            y, m = add_months(y, m, 1)
        month_keys = keys or month_range_ending(end_dt, 4)
    else:
        month_keys = month_range_ending(end_dt, 4)

    if start or end:
        period_label = f"{start.isoformat() if start else 'awal'} s.d. {end.isoformat() if end else 'akhir'}"
    else:
        period_label = "4 bulan terakhir berdasarkan tanggal trip"

    return ReportData(
        rows=rows,
        armada_summary={str(r.get("status_terkini") or "-"): safe_int(r.get("total")) for r in armada_rows},
        driver_summary={str(r.get("status") or "-"): safe_int(r.get("total")) for r in driver_rows},
        route_names=[str(r.get("nama_jalur") or "-") for r in route_rows],
        vehicle_types=[str(r.get("tipe_kendaraan") or "-") for r in vehicle_rows],
        month_keys=month_keys,
        period_label=period_label,
    )


def aggregate_report(data: ReportData) -> Dict[str, Any]:
    rows = data.rows
    month_keys = data.month_keys

    total_trip = len({safe_int(r.get("trip_id")) for r in rows if safe_int(r.get("trip_id"))})
    trip_selesai = len({safe_int(r.get("trip_id")) for r in rows if str(r.get("status_trip")) == "Selesai"})
    total_biaya = sum(safe_int(r.get("total_biaya")) for r in rows)
    total_bbm = sum(safe_int(r.get("biaya_bbm")) for r in rows)
    total_maintenance = sum(safe_int(r.get("biaya_maintenance")) for r in rows)
    total_ongkir = sum(safe_int(r.get("biaya_ongkir")) for r in rows)
    total_liter = sum(safe_float(r.get("liter_bbm")) for r in rows)

    total_armada = sum(data.armada_summary.values())
    armada_berjalan = data.armada_summary.get("Sedang Dalam Perjalanan", 0)
    utilisasi = round((armada_berjalan / total_armada) * 100, 1) if total_armada else 0.0

    biaya_operasional = {m: 0 for m in month_keys}
    route_series: Dict[str, Dict[str, int]] = {name: {m: 0 for m in month_keys} for name in data.route_names}
    armada_series: Dict[str, Dict[str, int]] = {name: {m: 0 for m in month_keys} for name in data.vehicle_types}

    # Set untuk menghindari double count jika satu trip punya lebih dari satu record biaya.
    route_trip_seen: set[Tuple[str, str, int]] = set()
    armada_seen: set[Tuple[str, str, int]] = set()

    for r in rows:
        m = month_key(r.get("tanggal"))
        if m not in month_keys:
            continue
        biaya_operasional[m] += safe_int(r.get("total_biaya"))

        route = str(r.get("nama_jalur") or "-")
        trip_id = safe_int(r.get("trip_id"))
        route_key = (m, route, trip_id)
        if route in route_series and route_key not in route_trip_seen:
            route_series[route][m] += 1
            route_trip_seen.add(route_key)

        tipe = str(r.get("tipe_kendaraan") or "-")
        armada_id = safe_int(r.get("armada_id"))
        armada_key = (m, tipe, armada_id)
        if tipe in armada_series and armada_key not in armada_seen:
            armada_series[tipe][m] += 1
            armada_seen.add(armada_key)

    status_counts: Dict[str, int] = {"Dijadwalkan": 0, "Berjalan": 0, "Selesai": 0, "Dibatalkan": 0}
    trip_status_seen: set[int] = set()
    for r in rows:
        trip_id = safe_int(r.get("trip_id"))
        if trip_id in trip_status_seen:
            continue
        status = str(r.get("status_trip") or "-")
        status_counts[status] = status_counts.get(status, 0) + 1
        trip_status_seen.add(trip_id)

    top_biaya = sorted(rows, key=lambda x: safe_int(x.get("total_biaya")), reverse=True)[:10]

    return {
        "month_keys": month_keys,
        "month_labels": [month_label(m) for m in month_keys],
        "kpi": {
            "total_trip": total_trip,
            "trip_selesai": trip_selesai,
            "total_biaya": total_biaya,
            "utilisasi": utilisasi,
            "total_bbm": total_bbm,
            "total_maintenance": total_maintenance,
            "total_ongkir": total_ongkir,
            "total_liter": total_liter,
        },
        "biaya_operasional": biaya_operasional,
        "route_series": route_series,
        "armada_series": armada_series,
        "status_counts": status_counts,
        "top_biaya": top_biaya,
    }


# -----------------------------
# Excel generation
# -----------------------------

def require_openpyxl():
    try:
        import openpyxl  # type: ignore
        from openpyxl import Workbook  # type: ignore
        from openpyxl.chart import LineChart, Reference  # type: ignore
        from openpyxl.styles import Alignment, Border, Font, PatternFill, Side  # type: ignore
        from openpyxl.worksheet.table import Table, TableStyleInfo  # type: ignore
        from openpyxl.utils import get_column_letter  # type: ignore
        return {
            "Workbook": Workbook,
            "LineChart": LineChart,
            "Reference": Reference,
            "Alignment": Alignment,
            "Border": Border,
            "Font": Font,
            "PatternFill": PatternFill,
            "Side": Side,
            "Table": Table,
            "TableStyleInfo": TableStyleInfo,
            "get_column_letter": get_column_letter,
        }
    except Exception as exc:
        raise RuntimeError("Install dependency Excel: pip install openpyxl") from exc


def style_range(ws, cell_range: str, fill=None, font=None, alignment=None, border=None):
    for row in ws[cell_range]:
        for cell in row:
            if fill:
                cell.fill = fill
            if font:
                cell.font = font
            if alignment:
                cell.alignment = alignment
            if border:
                cell.border = border


def export_excel(data: ReportData, agg: Dict[str, Any], output: str) -> None:
    ox = require_openpyxl()
    Workbook = ox["Workbook"]
    LineChart = ox["LineChart"]
    Reference = ox["Reference"]
    Alignment = ox["Alignment"]
    Border = ox["Border"]
    Font = ox["Font"]
    PatternFill = ox["PatternFill"]
    Side = ox["Side"]
    Table = ox["Table"]
    TableStyleInfo = ox["TableStyleInfo"]
    get_column_letter = ox["get_column_letter"]

    wb = Workbook()
    ws = wb.active
    ws.title = "Dashboard"
    detail = wb.create_sheet("Rincian Biaya")
    monthly = wb.create_sheet("Rekap Bulanan")
    top = wb.create_sheet("Top Biaya")

    navy = "0F172A"
    blue = "2563EB"
    cyan = "06B6D4"
    slate = "64748B"
    light = "F8FAFC"
    border_color = "E2E8F0"
    white = "FFFFFF"
    green = "16A34A"
    orange = "F59E0B"
    red = "DC2626"

    title_font = Font(name="Aptos Display", size=22, bold=True, color=navy)
    subtitle_font = Font(name="Aptos", size=10, color=slate)
    header_font = Font(name="Aptos", size=10, bold=True, color=white)
    body_font = Font(name="Aptos", size=10, color=navy)
    small_font = Font(name="Aptos", size=9, color=slate)
    fill_header = PatternFill("solid", fgColor=navy)
    fill_blue = PatternFill("solid", fgColor=blue)
    fill_light = PatternFill("solid", fgColor=light)
    thin = Side(style="thin", color=border_color)
    border = Border(left=thin, right=thin, top=thin, bottom=thin)

    # Dashboard title
    ws.merge_cells("A1:N1")
    ws["A1"] = "Laporan Operasional TujuhTrio"
    ws["A1"].font = title_font
    ws["A2"] = f"Periode: {data.period_label} | Dibuat: {datetime.now().strftime('%Y-%m-%d %H:%M')}"
    ws["A2"].font = subtitle_font
    ws["A2"].alignment = Alignment(horizontal="left")

    # KPI cards
    kpi = agg["kpi"]
    cards = [
        ("Total Trip", kpi["total_trip"], "trip"),
        ("Trip Selesai", kpi["trip_selesai"], "trip"),
        ("Total Biaya", idr(kpi["total_biaya"]), "rupiah"),
        ("Utilisasi Armada", f"{kpi['utilisasi']}%", "persen"),
        ("Biaya BBM", idr(kpi["total_bbm"]), "rupiah"),
        ("Maintenance", idr(kpi["total_maintenance"]), "rupiah"),
        ("Ongkir", idr(kpi["total_ongkir"]), "rupiah"),
        ("Liter BBM", round(kpi["total_liter"], 2), "liter"),
    ]
    positions = ["A4", "D4", "G4", "J4", "A7", "D7", "G7", "J7"]
    for (label, value, unit), pos in zip(cards, positions):
        col = ws[pos].column
        row = ws[pos].row

        # Jangan merge label dan value dalam satu blok vertikal.
        # Jika A4:C5 digabung, hanya A4 yang boleh diisi; A5 menjadi MergedCell
        # dan akan memunculkan error: MergedCell.value is read-only.
        ws.merge_cells(start_row=row, start_column=col, end_row=row, end_column=col + 2)
        ws.merge_cells(start_row=row + 1, start_column=col, end_row=row + 1, end_column=col + 2)

        top_left = ws.cell(row=row, column=col)
        top_left.value = label
        top_left.font = Font(name="Aptos", size=9, color=slate, bold=True)
        top_left.fill = fill_light
        top_left.alignment = Alignment(horizontal="left", vertical="center")
        top_left.border = border

        value_cell = ws.cell(row=row + 1, column=col)
        value_cell.value = value
        value_cell.font = Font(name="Aptos Display", size=15, bold=True, color=navy)
        value_cell.fill = fill_light
        value_cell.alignment = Alignment(horizontal="left", vertical="center")
        value_cell.border = border

        # Beri border/fill ke perimeter kartu secara aman tanpa mengisi value pada MergedCell.
        for rr in range(row, row + 2):
            for cc in range(col, col + 3):
                cell = ws.cell(rr, cc)
                cell.border = border
                cell.fill = fill_light

    # Rekap bulanan data table
    monthly_headers = ["Bulan", "Biaya Operasional"] + list(agg["route_series"].keys()) + list(agg["armada_series"].keys())
    monthly.append(monthly_headers)
    for m in agg["month_keys"]:
        monthly.append(
            [month_label(m), agg["biaya_operasional"].get(m, 0)]
            + [series.get(m, 0) for series in agg["route_series"].values()]
            + [series.get(m, 0) for series in agg["armada_series"].values()]
        )
    for cell in monthly[1]:
        cell.fill = fill_header
        cell.font = header_font
        cell.alignment = Alignment(horizontal="center")
        cell.border = border
    for row in monthly.iter_rows(min_row=2):
        for cell in row:
            cell.border = border
            cell.font = body_font
    monthly.freeze_panes = "A2"
    monthly.column_dimensions["A"].width = 16
    for i in range(2, len(monthly_headers) + 1):
        monthly.column_dimensions[get_column_letter(i)].width = 18
    monthly["B2"].number_format = '"Rp" #,##0'
    for row in monthly.iter_rows(min_row=2, min_col=2, max_col=2):
        for cell in row:
            cell.number_format = '"Rp" #,##0'

    # Charts on Dashboard from Rekap Bulanan
    row_count = max(2, len(agg["month_keys"]) + 1)
    chart1 = LineChart()
    chart1.title = "Biaya Operasional"
    chart1.style = 13
    chart1.y_axis.title = "Rupiah"
    chart1.x_axis.title = "Bulan"
    chart1.height = 7.2
    chart1.width = 15
    data_ref = Reference(monthly, min_col=2, min_row=1, max_row=row_count)
    cat_ref = Reference(monthly, min_col=1, min_row=2, max_row=row_count)
    chart1.add_data(data_ref, titles_from_data=True)
    chart1.set_categories(cat_ref)
    ws.add_chart(chart1, "A11")

    if agg["route_series"]:
        start_col = 3
        end_col = 2 + len(agg["route_series"])
        chart2 = LineChart()
        chart2.title = "Rute Aktif"
        chart2.style = 13
        chart2.y_axis.title = "Jumlah Trip"
        chart2.x_axis.title = "Bulan"
        chart2.height = 7.2
        chart2.width = 15
        chart2.add_data(Reference(monthly, min_col=start_col, max_col=end_col, min_row=1, max_row=row_count), titles_from_data=True)
        chart2.set_categories(cat_ref)
        ws.add_chart(chart2, "H11")

    if agg["armada_series"]:
        start_col = 3 + len(agg["route_series"])
        end_col = start_col + len(agg["armada_series"]) - 1
        chart3 = LineChart()
        chart3.title = "Armada Aktif"
        chart3.style = 13
        chart3.y_axis.title = "Jumlah Armada"
        chart3.x_axis.title = "Bulan"
        chart3.height = 7.2
        chart3.width = 15
        chart3.add_data(Reference(monthly, min_col=start_col, max_col=end_col, min_row=1, max_row=row_count), titles_from_data=True)
        chart3.set_categories(cat_ref)
        ws.add_chart(chart3, "A28")

    # Detail sheet
    detail_headers = [
        "No", "Tanggal", "Trip", "Status", "Armada", "Tipe", "Driver", "Jalur", "Jarak (km)",
        "Jenis BBM", "Liter", "Harga/L", "Ongkir", "Biaya BBM", "Maintenance", "Total", "Update"
    ]
    detail.append(detail_headers)
    for idx, r in enumerate(data.rows, start=1):
        detail.append([
            idx,
            normalize_date(r.get("tanggal")) or "",
            f"Trip #{safe_int(r.get('trip_id'))}",
            r.get("status_trip") or "-",
            r.get("nopol") or "-",
            r.get("tipe_kendaraan") or "-",
            r.get("nama_driver") or "-",
            r.get("nama_jalur") or "-",
            safe_int(r.get("jarak")),
            r.get("jenis_bbm") or "-",
            safe_float(r.get("liter_bbm")),
            safe_int(r.get("harga_bbm")),
            safe_int(r.get("biaya_ongkir")),
            safe_int(r.get("biaya_bbm")),
            safe_int(r.get("biaya_maintenance")),
            safe_int(r.get("total_biaya")),
            str(r.get("calculated_at") or "-"),
        ])
    for cell in detail[1]:
        cell.fill = fill_header
        cell.font = header_font
        cell.border = border
        cell.alignment = Alignment(horizontal="center", vertical="center")
    for row in detail.iter_rows(min_row=2):
        for cell in row:
            cell.border = border
            cell.font = body_font
            cell.alignment = Alignment(vertical="center")
    if len(data.rows) >= 1:
        table_ref = f"A1:Q{len(data.rows)+1}"
        tab = Table(displayName="TabelRincianBiaya", ref=table_ref)
        style = TableStyleInfo(name="TableStyleMedium2", showFirstColumn=False, showLastColumn=False, showRowStripes=True, showColumnStripes=False)
        tab.tableStyleInfo = style
        detail.add_table(tab)
    detail.freeze_panes = "A2"
    widths = [6, 13, 12, 14, 14, 12, 18, 26, 12, 12, 10, 12, 14, 14, 14, 14, 20]
    for idx, width in enumerate(widths, start=1):
        detail.column_dimensions[get_column_letter(idx)].width = width
    for col in [12, 13, 14, 15, 16]:
        for cell in detail.iter_cols(min_col=col, max_col=col, min_row=2):
            for c in cell:
                c.number_format = '"Rp" #,##0'
    for c in detail.iter_cols(min_col=11, max_col=11, min_row=2):
        for cell in c:
            cell.number_format = "0.00"

    # Top biaya sheet
    top_headers = ["Peringkat", "Trip", "Tanggal", "Jalur", "Armada", "Driver", "Total Biaya"]
    top.append(top_headers)
    for rank, r in enumerate(agg["top_biaya"], start=1):
        top.append([
            rank,
            f"Trip #{safe_int(r.get('trip_id'))}",
            normalize_date(r.get("tanggal")) or "",
            r.get("nama_jalur") or "-",
            r.get("nopol") or "-",
            r.get("nama_driver") or "-",
            safe_int(r.get("total_biaya")),
        ])
    for cell in top[1]:
        cell.fill = fill_header
        cell.font = header_font
        cell.border = border
        cell.alignment = Alignment(horizontal="center")
    for row in top.iter_rows(min_row=2):
        for cell in row:
            cell.border = border
            cell.font = body_font
    for cell in top.iter_cols(min_col=7, max_col=7, min_row=2):
        for c in cell:
            c.number_format = '"Rp" #,##0'
    top.freeze_panes = "A2"
    for idx, width in enumerate([10, 14, 13, 26, 16, 20, 16], start=1):
        top.column_dimensions[get_column_letter(idx)].width = width

    # Dashboard formatting
    for col in range(1, 15):
        ws.column_dimensions[get_column_letter(col)].width = 13
    ws.row_dimensions[1].height = 28
    ws.sheet_view.showGridLines = False
    for sheet in [monthly, detail, top]:
        sheet.sheet_view.showGridLines = False

    Path(output).parent.mkdir(parents=True, exist_ok=True)
    wb.save(output)


# -----------------------------
# PDF generation
# -----------------------------

def require_pdf_libs():
    try:
        import matplotlib
        matplotlib.use("Agg")
        import matplotlib.pyplot as plt  # type: ignore
        from reportlab.lib import colors  # type: ignore
        from reportlab.lib.enums import TA_LEFT  # type: ignore
        from reportlab.lib.pagesizes import A4, landscape  # type: ignore
        from reportlab.lib.styles import ParagraphStyle, getSampleStyleSheet  # type: ignore
        from reportlab.lib.units import cm  # type: ignore
        from reportlab.platypus import Image, Paragraph, SimpleDocTemplate, Spacer, Table, TableStyle  # type: ignore
        return {
            "plt": plt,
            "colors": colors,
            "TA_LEFT": TA_LEFT,
            "A4": A4,
            "landscape": landscape,
            "ParagraphStyle": ParagraphStyle,
            "getSampleStyleSheet": getSampleStyleSheet,
            "cm": cm,
            "Image": Image,
            "Paragraph": Paragraph,
            "SimpleDocTemplate": SimpleDocTemplate,
            "Spacer": Spacer,
            "Table": Table,
            "TableStyle": TableStyle,
        }
    except Exception as exc:
        raise RuntimeError("Install dependency PDF: pip install reportlab matplotlib") from exc


def create_line_chart_png(title: str, labels: List[str], series: Dict[str, List[float]], output: str, ylabel: str) -> str:
    libs = require_pdf_libs()
    plt = libs["plt"]
    plt.figure(figsize=(8.8, 3.5), dpi=150)
    x = list(range(len(labels)))
    if not series:
        series = {"Data": [0 for _ in labels]}
    for name, values in series.items():
        plt.plot(x, values, marker="o", linewidth=2, label=name)
    plt.title(title, fontsize=12, fontweight="bold", pad=10)
    plt.xticks(x, labels, fontsize=8)
    plt.yticks(fontsize=8)
    plt.ylabel(ylabel, fontsize=9)
    plt.grid(True, axis="y", alpha=0.25)
    if len(series) > 1:
        plt.legend(loc="upper center", bbox_to_anchor=(0.5, -0.18), ncol=min(4, len(series)), fontsize=8, frameon=False)
        plt.subplots_adjust(bottom=0.28)
    else:
        plt.subplots_adjust(bottom=0.15)
    plt.tight_layout()
    plt.savefig(output, bbox_inches="tight")
    plt.close()
    return output


def export_pdf(data: ReportData, agg: Dict[str, Any], output: str) -> None:
    libs = require_pdf_libs()
    colors = libs["colors"]
    landscape = libs["landscape"]
    A4 = libs["A4"]
    ParagraphStyle = libs["ParagraphStyle"]
    getSampleStyleSheet = libs["getSampleStyleSheet"]
    cm = libs["cm"]
    Image = libs["Image"]
    Paragraph = libs["Paragraph"]
    SimpleDocTemplate = libs["SimpleDocTemplate"]
    Spacer = libs["Spacer"]
    Table = libs["Table"]
    TableStyle = libs["TableStyle"]

    Path(output).parent.mkdir(parents=True, exist_ok=True)
    doc = SimpleDocTemplate(
        output,
        pagesize=landscape(A4),
        rightMargin=1.2 * cm,
        leftMargin=1.2 * cm,
        topMargin=1.0 * cm,
        bottomMargin=1.0 * cm,
    )

    styles = getSampleStyleSheet()
    title_style = ParagraphStyle(
        "ReportTitle",
        parent=styles["Title"],
        fontName="Helvetica-Bold",
        fontSize=18,
        textColor=colors.HexColor("#0F172A"),
        alignment=0,
        spaceAfter=6,
    )
    subtitle_style = ParagraphStyle(
        "ReportSubtitle",
        parent=styles["Normal"],
        fontName="Helvetica",
        fontSize=9,
        textColor=colors.HexColor("#64748B"),
        alignment=0,
        spaceAfter=10,
    )
    section_style = ParagraphStyle(
        "SectionTitle",
        parent=styles["Heading2"],
        fontName="Helvetica-Bold",
        fontSize=12,
        textColor=colors.HexColor("#0F172A"),
        spaceBefore=8,
        spaceAfter=6,
    )

    story: List[Any] = []
    story.append(Paragraph("Laporan Operasional TujuhTrio", title_style))
    story.append(Paragraph(f"Periode: {data.period_label} | Dibuat: {datetime.now().strftime('%Y-%m-%d %H:%M')}", subtitle_style))

    kpi = agg["kpi"]
    kpi_data = [
        ["Total Trip", "Trip Selesai", "Total Biaya", "Utilisasi Armada"],
        [str(kpi["total_trip"]), str(kpi["trip_selesai"]), idr(kpi["total_biaya"]), f"{kpi['utilisasi']}%"],
        ["Biaya BBM", "Maintenance", "Ongkir", "Liter BBM"],
        [idr(kpi["total_bbm"]), idr(kpi["total_maintenance"]), idr(kpi["total_ongkir"]), f"{kpi['total_liter']:.2f} L"],
    ]
    kpi_table = Table(kpi_data, colWidths=[6.5 * cm] * 4)
    kpi_table.setStyle(TableStyle([
        ("BACKGROUND", (0, 0), (-1, 0), colors.HexColor("#0F172A")),
        ("BACKGROUND", (0, 2), (-1, 2), colors.HexColor("#0F172A")),
        ("TEXTCOLOR", (0, 0), (-1, 0), colors.white),
        ("TEXTCOLOR", (0, 2), (-1, 2), colors.white),
        ("FONTNAME", (0, 0), (-1, 0), "Helvetica-Bold"),
        ("FONTNAME", (0, 2), (-1, 2), "Helvetica-Bold"),
        ("FONTNAME", (0, 1), (-1, 1), "Helvetica-Bold"),
        ("FONTNAME", (0, 3), (-1, 3), "Helvetica-Bold"),
        ("FONTSIZE", (0, 1), (-1, 1), 13),
        ("FONTSIZE", (0, 3), (-1, 3), 13),
        ("BACKGROUND", (0, 1), (-1, 1), colors.HexColor("#F8FAFC")),
        ("BACKGROUND", (0, 3), (-1, 3), colors.HexColor("#F8FAFC")),
        ("GRID", (0, 0), (-1, -1), 0.5, colors.HexColor("#E2E8F0")),
        ("VALIGN", (0, 0), (-1, -1), "MIDDLE"),
        ("LEFTPADDING", (0, 0), (-1, -1), 8),
        ("RIGHTPADDING", (0, 0), (-1, -1), 8),
        ("TOPPADDING", (0, 0), (-1, -1), 6),
        ("BOTTOMPADDING", (0, 0), (-1, -1), 6),
    ]))
    story.append(kpi_table)
    story.append(Spacer(1, 0.25 * cm))

    labels = agg["month_labels"]
    with tempfile.TemporaryDirectory() as tmpdir:
        biaya_png = os.path.join(tmpdir, "biaya_operasional.png")
        rute_png = os.path.join(tmpdir, "rute_aktif.png")
        armada_png = os.path.join(tmpdir, "armada_aktif.png")

        create_line_chart_png(
            "Biaya Operasional",
            labels,
            {"Total Biaya": [agg["biaya_operasional"].get(m, 0) for m in agg["month_keys"]]},
            biaya_png,
            "Rupiah",
        )
        create_line_chart_png(
            "Rute Aktif",
            labels,
            {name: [series.get(m, 0) for m in agg["month_keys"]] for name, series in agg["route_series"].items()},
            rute_png,
            "Jumlah Trip",
        )
        create_line_chart_png(
            "Armada Aktif",
            labels,
            {name: [series.get(m, 0) for m in agg["month_keys"]] for name, series in agg["armada_series"].items()},
            armada_png,
            "Jumlah Armada",
        )

        story.append(Paragraph("Grafik Operasional", section_style))
        chart_table = Table([
            [Image(biaya_png, width=12.4 * cm, height=5.0 * cm), Image(rute_png, width=12.4 * cm, height=5.0 * cm)],
            [Image(armada_png, width=12.4 * cm, height=5.0 * cm), ""],
        ], colWidths=[13.0 * cm, 13.0 * cm])
        chart_table.setStyle(TableStyle([
            ("VALIGN", (0, 0), (-1, -1), "TOP"),
            ("BOX", (0, 0), (-1, -1), 0.25, colors.HexColor("#E2E8F0")),
            ("INNERGRID", (0, 0), (-1, -1), 0.25, colors.HexColor("#E2E8F0")),
            ("BACKGROUND", (0, 0), (-1, -1), colors.white),
        ]))
        story.append(chart_table)
        story.append(Spacer(1, 0.25 * cm))

        story.append(Paragraph("Top Biaya Perjalanan", section_style))
        table_data = [["No", "Trip", "Tanggal", "Jalur", "Armada", "Driver", "Total"]]
        for idx, r in enumerate(agg["top_biaya"][:8], start=1):
            table_data.append([
                idx,
                f"Trip #{safe_int(r.get('trip_id'))}",
                str(normalize_date(r.get("tanggal")) or "-"),
                str(r.get("nama_jalur") or "-"),
                str(r.get("nopol") or "-"),
                str(r.get("nama_driver") or "-"),
                idr(r.get("total_biaya")),
            ])
        if len(table_data) == 1:
            table_data.append(["-", "Belum ada data", "-", "-", "-", "-", "-"])
        top_table = Table(table_data, colWidths=[1.0 * cm, 2.3 * cm, 2.4 * cm, 5.0 * cm, 3.0 * cm, 3.5 * cm, 3.0 * cm])
        top_table.setStyle(TableStyle([
            ("BACKGROUND", (0, 0), (-1, 0), colors.HexColor("#0F172A")),
            ("TEXTCOLOR", (0, 0), (-1, 0), colors.white),
            ("FONTNAME", (0, 0), (-1, 0), "Helvetica-Bold"),
            ("FONTSIZE", (0, 0), (-1, -1), 8),
            ("GRID", (0, 0), (-1, -1), 0.4, colors.HexColor("#E2E8F0")),
            ("ROWBACKGROUNDS", (0, 1), (-1, -1), [colors.white, colors.HexColor("#F8FAFC")]),
            ("VALIGN", (0, 0), (-1, -1), "MIDDLE"),
            ("LEFTPADDING", (0, 0), (-1, -1), 5),
            ("RIGHTPADDING", (0, 0), (-1, -1), 5),
        ]))
        story.append(top_table)
        doc.build(story)


# -----------------------------
# CLI
# -----------------------------

def build_parser() -> argparse.ArgumentParser:
    parser = argparse.ArgumentParser(description="Export laporan operasional TujuhTrio")
    parser.add_argument("--format", choices=["xlsx", "pdf"], required=True)
    parser.add_argument("--output", required=True)
    parser.add_argument("--start", default=None, help="Tanggal awal YYYY-MM-DD")
    parser.add_argument("--end", default=None, help="Tanggal akhir YYYY-MM-DD")
    parser.add_argument("--host", default=os.getenv("DB_HOST", "localhost"))
    parser.add_argument("--user", default=os.getenv("DB_USER", "root"))
    parser.add_argument("--password", default=os.getenv("DB_PASSWORD", ""))
    parser.add_argument("--database", default=os.getenv("DB_NAME", "data_distribusi"))
    return parser


def main() -> int:
    args = build_parser().parse_args()
    try:
        data = fetch_report_data(args)
        agg = aggregate_report(data)
        if args.format == "xlsx":
            export_excel(data, agg, args.output)
        else:
            export_pdf(data, agg, args.output)
        print(args.output)
        return 0
    except Exception as exc:
        print(f"ERROR: {exc}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
