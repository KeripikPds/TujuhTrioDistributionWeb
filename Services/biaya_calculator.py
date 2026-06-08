#!/usr/bin/env python3
"""
Backend perhitungan biaya operasional TujuhTrio.
Rumus:
- ongkir = gaji_driver armada + uang_makan driver
- biaya_bbm = (jarak / konsumsi_bbm_km_per_liter) * harga_bbm
- biaya_maintenance = jarak * maintenance_per_km_by_tipe_kendaraan
- total = ongkir + biaya_bbm + biaya_maintenance
"""
import argparse
import json
import re
from decimal import Decimal, ROUND_HALF_UP
from datetime import datetime


def import_mysql_driver():
    try:
        import pymysql  # type: ignore
        return "pymysql", pymysql
    except Exception:
        pass
    try:
        import mysql.connector  # type: ignore
        return "mysql.connector", mysql.connector
    except Exception as exc:
        raise RuntimeError("Install salah satu library Python MySQL: pip install PyMySQL atau pip install mysql-connector-python") from exc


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
            autocommit=False,
        )
    return driver.connect(
        host=args.host,
        user=args.user,
        password=args.password,
        database=args.database,
        autocommit=False,
    )


def fetchone_dict(cursor):
    row = cursor.fetchone()
    if row is None:
        return None
    if isinstance(row, dict):
        return row
    cols = [c[0] for c in cursor.description]
    return dict(zip(cols, row))


def fetchall_dict(cursor):
    rows = cursor.fetchall()
    if not rows:
        return []
    if isinstance(rows[0], dict):
        return rows
    cols = [c[0] for c in cursor.description]
    return [dict(zip(cols, row)) for row in rows]


def parse_konsumsi_bbm(value):
    """Ambil angka dari enum seperti '9 km/Liter' -> Decimal(9)."""
    text = str(value or "")
    match = re.search(r"\d+(?:[\.,]\d+)?", text)
    if not match:
        return Decimal("0")
    return Decimal(match.group(0).replace(",", "."))


def maintenance_per_km(tipe):
    mapping = {
        "Pickup": 1000,
        "CDE": 1800,
        "CDD": 2500,
    }
    return int(mapping.get(str(tipe or ""), 0))


def money_round(value):
    return int(Decimal(value).quantize(Decimal("1"), rounding=ROUND_HALF_UP))


def ensure_biaya_columns(cursor):
    cursor.execute("SHOW COLUMNS FROM biaya")
    existing = {row["Field"] if isinstance(row, dict) else row[0] for row in cursor.fetchall()}
    migrations = {
        "biaya_ongkir": "ALTER TABLE biaya ADD COLUMN biaya_ongkir INT(11) NOT NULL DEFAULT 0 AFTER operasional_id",
        "biaya_bbm": "ALTER TABLE biaya ADD COLUMN biaya_bbm INT(11) NOT NULL DEFAULT 0 AFTER biaya_ongkir",
        "biaya_maintenance": "ALTER TABLE biaya ADD COLUMN biaya_maintenance INT(11) NOT NULL DEFAULT 0 AFTER biaya_bbm",
        "total_biaya": "ALTER TABLE biaya ADD COLUMN total_biaya INT(11) NOT NULL DEFAULT 0 AFTER biaya_maintenance",
        "liter_bbm": "ALTER TABLE biaya ADD COLUMN liter_bbm DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER total_biaya",
        "maintenance_per_km": "ALTER TABLE biaya ADD COLUMN maintenance_per_km INT(11) NOT NULL DEFAULT 0 AFTER liter_bbm",
        "calculated_at": "ALTER TABLE biaya ADD COLUMN calculated_at DATETIME NULL AFTER maintenance_per_km",
    }
    for col, sql in migrations.items():
        if col not in existing:
            cursor.execute(sql)


def biaya_ids_to_process(cursor, biaya_id=None, all_rows=False):
    if all_rows:
        cursor.execute("SELECT id FROM biaya ORDER BY id ASC")
        return [int(row["id"]) for row in fetchall_dict(cursor)]
    return [int(biaya_id)]


def get_biaya_context(cursor, biaya_id):
    cursor.execute(
        """
        SELECT
            biaya.id AS biaya_id,
            biaya.trip_id,
            biaya.bbm_id,
            trip.armada_id,
            trip.driver_id,
            trip.jalur_id,
            armada.tipe_kendaraan,
            armada.bbm AS konsumsi_bbm,
            armada.gaji_driver,
            drivers.uang_makan,
            jalur.jarak
        FROM biaya
        JOIN trip ON biaya.trip_id = trip.id
        JOIN armada ON trip.armada_id = armada.id
        JOIN drivers ON trip.driver_id = drivers.id
        JOIN jalur ON trip.jalur_id = jalur.id
        WHERE biaya.id = %s
        """,
        (biaya_id,),
    )
    return fetchone_dict(cursor)


def get_bbm_price(cursor, bbm_id, armada_id, jalur_id):
    if int(bbm_id or 0) > 0:
        cursor.execute("SELECT id, jenis_bbm, harga FROM bbm WHERE id = %s", (bbm_id,))
        row = fetchone_dict(cursor)
        if row:
            return row

    cursor.execute(
        """
        SELECT id, jenis_bbm, harga
        FROM bbm
        WHERE armada_id = %s AND jalur_id = %s
        ORDER BY id DESC
        LIMIT 1
        """,
        (armada_id, jalur_id),
    )
    row = fetchone_dict(cursor)
    if row:
        return row

    cursor.execute("SELECT id, jenis_bbm, harga FROM bbm ORDER BY id DESC LIMIT 1")
    return fetchone_dict(cursor) or {"id": 0, "jenis_bbm": "-", "harga": 0}


def calculate_one(cursor, biaya_id):
    ctx = get_biaya_context(cursor, biaya_id)
    if not ctx:
        return {"biaya_id": biaya_id, "updated": False, "error": "Data biaya/trip tidak lengkap"}

    bbm_price = get_bbm_price(cursor, ctx["bbm_id"], ctx["armada_id"], ctx["jalur_id"])
    jarak = Decimal(str(ctx.get("jarak") or 0))
    konsumsi = parse_konsumsi_bbm(ctx.get("konsumsi_bbm"))
    harga_bbm = Decimal(str(bbm_price.get("harga") or 0))

    liter = Decimal("0")
    if konsumsi > 0:
        liter = jarak / konsumsi

    biaya_bbm = money_round(liter * harga_bbm)
    biaya_ongkir = int(ctx.get("gaji_driver") or 0) + int(ctx.get("uang_makan") or 0)
    maintenance_km = maintenance_per_km(ctx.get("tipe_kendaraan"))
    biaya_maintenance = int(jarak) * maintenance_km
    total = biaya_ongkir + biaya_bbm + biaya_maintenance
    calculated_at = datetime.now().strftime("%Y-%m-%d %H:%M:%S")

    cursor.execute(
        """
        UPDATE biaya
        SET bbm_id = %s,
            biaya_ongkir = %s,
            biaya_bbm = %s,
            biaya_maintenance = %s,
            total_biaya = %s,
            liter_bbm = %s,
            maintenance_per_km = %s,
            calculated_at = %s
        WHERE id = %s
        """,
        (
            int(bbm_price.get("id") or 0),
            biaya_ongkir,
            biaya_bbm,
            biaya_maintenance,
            total,
            str(liter.quantize(Decimal("0.01"), rounding=ROUND_HALF_UP)),
            maintenance_km,
            calculated_at,
            biaya_id,
        ),
    )
    return {
        "biaya_id": biaya_id,
        "updated": True,
        "biaya_ongkir": biaya_ongkir,
        "biaya_bbm": biaya_bbm,
        "biaya_maintenance": biaya_maintenance,
        "total_biaya": total,
    }


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--host", default="localhost")
    parser.add_argument("--user", default="root")
    parser.add_argument("--password", default="")
    parser.add_argument("--database", default="data_distribusi")
    parser.add_argument("--biaya-id", type=int, default=None)
    parser.add_argument("--all", action="store_true")
    args = parser.parse_args()

    conn = connect_db(args)
    cursor = conn.cursor()
    try:
        ensure_biaya_columns(cursor)
        ids = biaya_ids_to_process(cursor, args.biaya_id, args.all)
        results = [calculate_one(cursor, biaya_id) for biaya_id in ids]
        conn.commit()
        print(json.dumps({"ok": True, "count": len(results), "results": results}, ensure_ascii=False))
    except Exception as exc:
        conn.rollback()
        print(json.dumps({"ok": False, "error": str(exc)}, ensure_ascii=False))
        raise
    finally:
        cursor.close()
        conn.close()


if __name__ == "__main__":
    main()
