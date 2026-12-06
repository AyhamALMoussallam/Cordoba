import { useEffect, useState, type FormEvent } from "react";
import { Navigate, useNavigate, Link } from "react-router-dom";
import { useAuth } from "../auth";
import { Logo } from "../components/Logo";
import { ApiError, api } from "../api";

function formatCountdown(seconds: number): string {
  const s = Math.max(0, seconds);
  if (s >= 86400) {
    const d = Math.ceil(s / 86400);
    return d === 1 ? "يوم واحد" : `${d} أيام`;
  }
  if (s >= 3600) {
    const h = Math.floor(s / 3600);
    const m = Math.ceil((s % 3600) / 60);
    if (m <= 0) return h === 1 ? "ساعة واحدة" : `${h} ساعات`;
    return `${h}:${String(m).padStart(2, "0")} ساعة`;
  }
  const m = Math.floor(s / 60);
  const sec = s % 60;
  if (m <= 0) return `${sec} ثانية`;
  return `${m}:${String(sec).padStart(2, "0")} دقيقة`;
}

export function LoginPage() {
  const { admin, loading, login } = useAuth();
  const navigate = useNavigate();
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [lockedUntil, setLockedUntil] = useState<number | null>(null);
  const [tick, setTick] = useState(0);

  useEffect(() => {
    void api.loginLockout().then((status) => {
      if (status.locked && status.locked_until) {
        setLockedUntil(status.locked_until);
        setError(status.message ?? "");
      }
    });
  }, []);

  useEffect(() => {
    if (!lockedUntil) return;
    const id = window.setInterval(() => setTick((n) => n + 1), 1000);
    return () => window.clearInterval(id);
  }, [lockedUntil]);

  const secondsLeft = lockedUntil ? lockedUntil - Math.floor(Date.now() / 1000) : 0;
  const isLocked = secondsLeft > 0;

  useEffect(() => {
    if (lockedUntil && secondsLeft <= 0) {
      setLockedUntil(null);
      setError("");
    }
  }, [lockedUntil, secondsLeft, tick]);

  if (!loading && admin) {
    return <Navigate to="/admin" replace />;
  }

  async function onSubmit(event: FormEvent) {
    event.preventDefault();
    if (isLocked) return;
    setError("");
    setSubmitting(true);
    try {
      await login(email, password);
      navigate("/admin");
    } catch (err) {
      if (err instanceof ApiError && err.lockedUntil) {
        setLockedUntil(err.lockedUntil);
      }
      setError(err instanceof Error ? err.message : "تعذر تسجيل الدخول");
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <div className="flex min-h-screen items-center justify-center bg-cordoba-deep px-4">
      <form onSubmit={(event) => void onSubmit(event)} className="w-full max-w-md rounded-[2rem] bg-white p-8 shadow-2xl">
        <div className="flex justify-center">
          <Logo />
        </div>
        <h1 className="mt-6 text-2xl font-extrabold text-cordoba">دخول لوحة التحكم</h1>
        <p className="mt-2 text-sm text-muted">مخصص لمدراء قرطبة فقط. لا يمكن للزوار الدخول إلى هذه الصفحة.</p>
        <Link to="/" className="mt-2 inline-block text-sm font-bold text-cordoba hover:underline">
          العودة إلى الموقع
        </Link>
        <label className="mt-6 block text-sm font-bold">البريد الإلكتروني</label>
        <input
          type="email"
          required
          value={email}
          disabled={isLocked}
          onChange={(event) => setEmail(event.target.value)}
          className="mt-2 w-full rounded-2xl border border-black/10 bg-white px-4 py-3 outline-none disabled:opacity-60"
        />
        <label className="mt-4 block text-sm font-bold">كلمة المرور</label>
        <input
          type="password"
          required
          value={password}
          disabled={isLocked}
          onChange={(event) => setPassword(event.target.value)}
          className="mt-2 w-full rounded-2xl border border-black/10 bg-white px-4 py-3 outline-none disabled:opacity-60"
        />
        {error && (
          <p className="mt-4 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">
            {error}
            {isLocked && (
              <span className="mt-1 block font-bold">الوقت المتبقي: {formatCountdown(secondsLeft)}</span>
            )}
          </p>
        )}
        <button
          type="submit"
          disabled={submitting || isLocked}
          className="mt-6 w-full rounded-2xl bg-cordoba py-3 font-bold text-white disabled:opacity-60"
        >
          {submitting ? "جاري الدخول..." : isLocked ? "الدخول مقفول مؤقتاً" : "تسجيل الدخول"}
        </button>
      </form>
    </div>
  );
}