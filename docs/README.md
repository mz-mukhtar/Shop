# Documentation map

The application source on local `main` incorporates cPanel candidate `d394e58f4bf00a5373d4b21073483c018f1d28a2`. Read the matching [release manifest](../releases/README.md) before comparing a video, package or deployment record. Local test results, an operator's host report and recorded host acceptance are distinct evidence.

## Current guides

| Need | Document |
| --- | --- |
| Install on a workstation | [Development setup](development/SETUP.md) or [local Docker setup](../deploy/docker/README.md) |
| Verify code and extracted releases | [Testing](development/TESTING.md) |
| Understand implemented boundaries | [Architecture overview](architecture/ARCHITECTURE_OVERVIEW.md) and [MVP scope](architecture/MVP_SCOPE.md) |
| Read approved business rules | [Decision register](architecture/ARCHITECTURE_DECISIONS.md), [domain contracts](architecture/DOMAIN_CONTRACTS.md), [role matrix](architecture/ROLE_PERMISSION_MATRIX.md) |
| Install or upgrade on cPanel | [File Manager installer](operations/WEB_INSTALLER.md), [cPanel runbook](operations/CPANEL_PREPRODUCTION.md), [deployment readiness](operations/DEPLOYMENT_READINESS.md) |
| Upgrade existing records | [Database migrations](operations/DATABASE_MIGRATIONS.md) and [legacy inventory cutover](operations/LEGACY_INVENTORY_CUTOVER.md) |

## Historical design and review records

[Project audit](../PROJECT_AUDIT.md), [database compatibility plan](architecture/DATABASE_COMPATIBILITY.md), [P-05 proposal](architecture/P05_DECISION_RECOMMENDATION.md) and [Shope_Market reuse matrix](architecture/SHOPE_MARKET_REUSE_MATRIX.md) preserve dated reasoning. Their source observations and scores are not current feature or release claims. The dated approvals in the decision register remain the authority for business rules.

## Release evidence

The [cPanel ZIP](../releases/cpanel/d394e58/) contains source from `d394e58` and has a matching checksum and local qualification record. The [17:16 walkthrough and companion guide](../releases/walkthrough/main-95bbd2f/) were recorded from its ancestor `95bbd2f`; they do not show every later workspace or contact feature. Both are synthetic demonstrations, not evidence of live trading or Yegara acceptance.
