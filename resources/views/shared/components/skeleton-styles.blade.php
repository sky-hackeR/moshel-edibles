@once
    <style>
        @keyframes moshel-skeleton-shimmer {
            100% { transform: translateX(100%); }
        }

        .moshel-skeleton {
            position: relative;
            display: block;
            overflow: hidden;
            background: #e9edf3;
            border-radius: 6px;
        }

        .moshel-skeleton::after {
            position: absolute;
            inset: 0;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, .72), transparent);
            content: '';
            transform: translateX(-100%);
            animation: moshel-skeleton-shimmer 1.25s ease-in-out infinite;
        }

        .moshel-skeleton-line {
            height: 11px;
            margin-bottom: 9px;
        }

        .moshel-receipt-skeleton {
            border: 1px solid #e9ecef;
            border-radius: 10px;
            padding: 18px;
            background: #fff;
        }

        .moshel-production-skeleton-row td {
            padding-top: 14px;
            padding-bottom: 14px;
        }

        .moshel-excel-analysis-skeleton {
            position: absolute;
            z-index: 3;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: rgba(248, 250, 252, .96);
        }

        .moshel-excel-analysis-card {
            width: min(100%, 420px);
            padding: 24px;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 10px 26px rgba(15, 23, 42, .08);
        }

        @media (prefers-reduced-motion: reduce) {
            .moshel-skeleton::after {
                animation: none;
            }
        }
    </style>
@endonce
