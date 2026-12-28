-- ============================================================================
-- Hotel The Blue Moon - Hardened 3NF PostgreSQL / Supabase Database Schema
-- Project: Hotel The Blue Moon (uwdvkmromrgxftjtfqqs)
-- Region: ap-south-1 (Mumbai)
-- ============================================================================

CREATE EXTENSION IF NOT EXISTS "pgcrypto" WITH SCHEMA extensions;

-- ----------------------------------------------------------------------------
-- 1. CUSTOMER TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.customer (
    customer_id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name TEXT NOT NULL,
    national_id TEXT UNIQUE NOT NULL,
    address TEXT,
    email TEXT UNIQUE NOT NULL,
    phone TEXT NOT NULL,
    username TEXT UNIQUE NOT NULL,
    password_hash TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- ----------------------------------------------------------------------------
-- 2. ROOM TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.room (
    room_no TEXT PRIMARY KEY,
    room_type TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'available' CHECK (status IN ('available', 'occupied', 'maintenance', 'cleaning', 'reserved'))
);

-- ----------------------------------------------------------------------------
-- 3. ROOM_PRICING TABLE (Composite PK: room_no + period, 2NF/3NF)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.room_pricing (
    room_no TEXT NOT NULL REFERENCES public.room(room_no) ON DELETE CASCADE,
    period TEXT NOT NULL CHECK (period IN ('night', 'day', 'full_day')),
    price NUMERIC(10, 2) NOT NULL CHECK (price >= 0),
    PRIMARY KEY (room_no, period)
);

-- ----------------------------------------------------------------------------
-- 4. BOOKING TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.booking (
    booking_id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    customer_id BIGINT NOT NULL REFERENCES public.customer(customer_id) ON DELETE RESTRICT,
    room_no TEXT NOT NULL REFERENCES public.room(room_no) ON DELETE RESTRICT,
    booking_status TEXT NOT NULL DEFAULT 'pending' CHECK (booking_status IN ('pending', 'confirmed', 'checked_in', 'checked_out', 'cancelled')),
    check_in_date DATE NOT NULL,
    check_out_date DATE NOT NULL,
    period TEXT NOT NULL CHECK (period IN ('night', 'day', 'full_day')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT check_dates CHECK (check_out_date >= check_in_date)
);

CREATE INDEX IF NOT EXISTS booking_customer_id_idx ON public.booking(customer_id);
CREATE INDEX IF NOT EXISTS booking_room_no_idx ON public.booking(room_no);
CREATE INDEX IF NOT EXISTS booking_dates_idx ON public.booking(check_in_date, check_out_date);

-- ----------------------------------------------------------------------------
-- 5. INVOICE TABLE (1-to-1 unique FK with booking)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.invoice (
    invoice_id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    booking_id BIGINT NOT NULL UNIQUE REFERENCES public.booking(booking_id) ON DELETE RESTRICT,
    invoice_date TIMESTAMPTZ NOT NULL DEFAULT now(),
    amount NUMERIC(10, 2) NOT NULL CHECK (amount >= 0)
);

-- ----------------------------------------------------------------------------
-- 6. EMPLOYEE TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.employee (
    employee_id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name TEXT NOT NULL,
    national_id TEXT UNIQUE NOT NULL,
    address TEXT,
    designation TEXT NOT NULL,
    date_of_birth DATE,
    email TEXT UNIQUE NOT NULL,
    phone TEXT NOT NULL,
    username TEXT UNIQUE NOT NULL,
    password_hash TEXT NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT true,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- ----------------------------------------------------------------------------
-- 7. LOGIN_HISTORY TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.login_history (
    login_id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    employee_id BIGINT NOT NULL REFERENCES public.employee(employee_id) ON DELETE CASCADE,
    login_time TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS login_history_employee_idx ON public.login_history(employee_id, login_time DESC);

-- ----------------------------------------------------------------------------
-- 8. STAFF_SESSION TABLE (Server-side cryptographically random session tokens)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.staff_session (
    token TEXT PRIMARY KEY,
    employee_id BIGINT NOT NULL REFERENCES public.employee(employee_id) ON DELETE CASCADE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    expires_at TIMESTAMPTZ NOT NULL DEFAULT (now() + INTERVAL '12 hours')
);

CREATE INDEX IF NOT EXISTS staff_session_emp_idx ON public.staff_session(employee_id);

-- ----------------------------------------------------------------------------
-- 9. SALARY TABLE (1-to-1 PoLP & 3NF separation)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.salary (
    employee_id BIGINT PRIMARY KEY REFERENCES public.employee(employee_id) ON DELETE CASCADE,
    basic_salary NUMERIC(10, 2) NOT NULL CHECK (basic_salary >= 0)
);

-- ----------------------------------------------------------------------------
-- 10. CONTACT_MESSAGES TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.contact_messages (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    name TEXT NOT NULL,
    email TEXT NOT NULL,
    subject TEXT,
    message TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- ----------------------------------------------------------------------------
-- ROW LEVEL SECURITY (RLS) POLICIES
-- ----------------------------------------------------------------------------
ALTER TABLE public.customer ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.room ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.room_pricing ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.booking ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.invoice ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.employee ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.login_history ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.staff_session ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.salary ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.contact_messages ENABLE ROW LEVEL SECURITY;

-- Note: Transactional writes (bookings, customers, invoices, HR, pricing) are executed
-- exclusively via hardened SECURITY DEFINER RPCs with immutable search_path and session checks.
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_policies WHERE tablename = 'room' AND policyname = 'Anyone can view rooms') THEN
        CREATE POLICY "Anyone can view rooms" ON public.room FOR SELECT USING (true);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_policies WHERE tablename = 'room_pricing' AND policyname = 'Anyone can view room pricing') THEN
        CREATE POLICY "Anyone can view room pricing" ON public.room_pricing FOR SELECT USING (true);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_policies WHERE tablename = 'contact_messages' AND policyname = 'Anyone can submit contact messages') THEN
        CREATE POLICY "Anyone can submit contact messages" ON public.contact_messages FOR INSERT WITH CHECK (true);
    END IF;
END $$;

-- ============================================================================
-- SECURED RPCs (All pinned to search_path = public, extensions)
-- See migrations:
--   • harden_schema_constraints_and_sessions
--   • secure_staff_sessions_and_auth_rpcs
--   • secure_all_booking_room_manager_rpcs
--   • lock_legacy_overloads_search_path
-- ============================================================================
