<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>الصفحة غير موجودة | {{ config('app.name', 'تطبيقنا') }}</title>
    <meta name="robots" content="noindex, nofollow">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@300;400;500;700;900&display=swap" rel="stylesheet">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #6366f1;
            --primary-dark: #4f46e5;
            --primary-light: #818cf8;
            --bg: #0f172a;
            --bg-card: #1e293b;
            --text: #f1f5f9;
            --text-muted: #94a3b8;
        }

        body {
            font-family: 'Tajawal', sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            overflow: hidden;
            position: relative;
        }

        /* خلفية متحركة */
        body::before {
            content: '';
            position: absolute;
            width: 600px;
            height: 600px;
            background: radial-gradient(circle, rgba(99, 102, 241, 0.15) 0%, transparent 70%);
            top: -200px;
            right: -200px;
            border-radius: 50%;
            animation: float 8s ease-in-out infinite;
        }

        body::after {
            content: '';
            position: absolute;
            width: 500px;
            height: 500px;
            background: radial-gradient(circle, rgba(139, 92, 246, 0.12) 0%, transparent 70%);
            bottom: -150px;
            left: -150px;
            border-radius: 50%;
            animation: float 10s ease-in-out infinite reverse;
        }

        @keyframes float {
            0%, 100% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(30px, -30px) scale(1.1); }
        }

        .container {
            text-align: center;
            max-width: 600px;
            width: 100%;
            z-index: 1;
            position: relative;
            animation: fadeIn 0.8s ease-out;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* شعار التطبيق */
        .logo {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            border-radius: 20px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 32px;
            box-shadow: 0 10px 30px rgba(99, 102, 241, 0.4);
            animation: pulse 2s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% { box-shadow: 0 10px 30px rgba(99, 102, 241, 0.4); }
            50% { box-shadow: 0 10px 40px rgba(99, 102, 241, 0.6); }
        }

        .logo svg {
            width: 44px;
            height: 44px;
            stroke: white;
            <img src="{{ asset('assets/img/image_8570de7c.jpg') }}" alt="Logo" style="width: 100%; border-radius: 20px;">
        }

        /* رقم 404 */
        .error-code {
            font-size: 140px;
            font-weight: 900;
            line-height: 1;
            background: linear-gradient(135deg, var(--primary-light) 0%, var(--primary) 50%, #a78bfa 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 16px;
            letter-spacing: -5px;
            position: relative;
            display: inline-block;
        }

        .error-code::before,
        .error-code::after {
            content: '404';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            opacity: 0.3;
        }

        .error-code::before {
            transform: translate(-3px, -3px);
            filter: blur(8px);
            background: linear-gradient(135deg, #ec4899, #6366f1);
        }

        /* عنوان */
        .title {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 12px;
            color: var(--text);
        }

        /* وصف */
        .description {
            font-size: 16px;
            color: var(--text-muted);
            line-height: 1.8;
            margin-bottom: 40px;
            max-width: 480px;
            margin-left: auto;
            margin-right: auto;
        }

        /* المسار الذي حاول المستخدم الوصول إليه */
        .url-path {
            display: inline-block;
            background: var(--bg-card);
            border: 1px solid rgba(148, 163, 184, 0.15);
            padding: 10px 18px;
            border-radius: 10px;
            font-family: 'Courier New', monospace;
            font-size: 14px;
            color: var(--primary-light);
            margin-bottom: 40px;
            direction: ltr;
            word-break: break-all;
            max-width: 100%;
        }

        .url-path::before {
            content: '🔗 ';
            margin-left: 6px;
        }

        /* الأزرار */
        .actions {
            display: flex;
            gap: 12px;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn {
            padding: 14px 32px;
            border-radius: 12px;
            font-family: inherit;
            font-size: 15px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            cursor: pointer;
            border: none;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
            box-shadow: 0 4px 15px rgba(99, 102, 241, 0.4);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(99, 102, 241, 0.5);
        }

        .btn-secondary {
            background: transparent;
            color: var(--text);
            border: 1.5px solid rgba(148, 163, 184, 0.3);
        }

        .btn-secondary:hover {
            border-color: var(--primary-light);
            color: var(--primary-light);
            transform: translateY(-2px);
        }

        /* شبكة النقاط الخلفية */
        .grid-dots {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: radial-gradient(rgba(148, 163, 184, 0.15) 1px, transparent 1px);
            background-size: 30px 30px;
            mask-image: radial-gradient(ellipse at center, black 30%, transparent 70%);
            -webkit-mask-image: radial-gradient(ellipse at center, black 30%, transparent 70%);
            pointer-events: none;
            z-index: 0;
        }

        /* استجابة للشاشات الصغيرة */
        @media (max-width: 480px) {
            .error-code {
                font-size: 100px;
            }
            .title {
                font-size: 22px;
            }
            .description {
                font-size: 14px;
            }
            .btn {
                padding: 12px 24px;
                font-size: 14px;
                width: 100%;
                justify-content: center;
            }
            .actions {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>

    <div class="grid-dots"></div>

    <div class="container">

        {{-- شعار التطبيق — يمكنك استبدال الأيقونة بشعارك --}}
        <div class="logo">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
            </svg>
            {{-- <img src="{{ assets('assets/img/image_8570de7c.jpg') }}"> --}}
        </div>

        <div class="error-code">404</div>

        <h1 class="title">عذراً، الصفحة غير موجودة</h1>

        <p class="description">
            يبدو أنك وصلت إلى رابط غير صحيح أو أن الصفحة التي تبحث عنها قد تم نقلها أو حذفها.
        </p>

        {{-- عرض المسار الذي حاول المستخدم الوصول إليه --}}
        {{-- @if(request()->path() !== '/')
            <div class="url-path">{{ Str::limit(request()->fullUrl(), 60) }}</div>
        @endif --}}

        <div class="actions">
            <a href="{{ url('/') }}" class="btn btn-primary">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
                </svg>
                العودة للرئيسية
            </a>

            <button onclick="history.back()" class="btn btn-secondary">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                </svg>
                الصفحة السابقة
            </button>
        </div>

    </div>

</body>
</html>
