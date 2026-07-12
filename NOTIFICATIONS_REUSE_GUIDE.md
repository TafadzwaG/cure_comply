# Notifications Reuse Guide

This project uses a database-backed in-app notification center with optional email delivery, an Inertia shared unread count, a sidebar badge, and Sonner toast styling.

## Stack

- Backend: Laravel model, migrations, controller, policy, service.
- Frontend: Inertia React, TypeScript, Tailwind, shadcn-style UI components, `lucide-react`.
- Toasts: `sonner`, mounted once at the Inertia app root.

## Data Model

Table: `app_notifications`

Required columns:

```php
$table->id();
$table->foreignId('tenant_id')->nullable()->index();
$table->foreignId('user_id')->index();
$table->string('type');
$table->string('title');
$table->text('message');
$table->string('action_url')->nullable();
$table->json('meta')->nullable();
$table->boolean('is_read')->default(false);
$table->timestamp('read_at')->nullable();
$table->timestamps();
```

Model behavior:

```php
class AppNotification extends Model
{
    protected $fillable = [
        'tenant_id',
        'user_id',
        'type',
        'title',
        'message',
        'action_url',
        'meta',
        'is_read',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'is_read' => 'boolean',
            'read_at' => 'datetime',
            'meta' => 'array',
        ];
    }
}
```

## Creating Notifications

Notifications are created through `AppNotificationService::sendToUser()`. It stores the in-app row, logs an audit event, and can optionally send an email.

```php
app(AppNotificationService::class)->sendToUser(
    user: $user,
    type: 'assignment_due',
    title: 'Assignment due soon',
    message: 'One assignment is due tomorrow.',
    actionUrl: '/assignments/123',
    meta: ['assignment_id' => 123],
    sendMail: true,
    mailSubject: 'Assignment due soon',
    mailActionLabel: 'Open assignment',
);
```

Important behavior:

- `tenant_id` is copied from the target user.
- `is_read` defaults to `false`.
- Relative `action_url` values are converted to absolute URLs only for email.
- In-app opening keeps the original `action_url` and redirects to it.

## Routes

These routes live inside the authenticated app route group:

```php
Route::get('notifications', [AppNotificationController::class, 'index'])->name('notifications.index');
Route::patch('notifications/read-all', [AppNotificationController::class, 'markAllRead'])->name('notifications.read-all');
Route::get('notifications/{appNotification}/open', [AppNotificationController::class, 'open'])->name('notifications.open');
Route::patch('notifications/{appNotification}', [AppNotificationController::class, 'update'])->name('notifications.update');
```

## Controller Flow

The index page:

- Authorizes `viewAny`.
- Shows only notifications for `request()->user()->id`.
- Supports `search`, `status`, `type`, `sort`, `direction`, and `per_page`.
- Loads the related tenant.
- Returns paginated notifications, filters, stats, and distinct types.

Read actions:

- `markAllRead()` updates only unread notifications for the current user.
- `open()` marks the notification as read, then redirects to `action_url` or back to the notification index.
- `update()` marks one notification as read and returns back.

Shared read payload:

```php
[
    'is_read' => true,
    'read_at' => now(),
]
```

## Inertia Shared Props

`HandleInertiaRequests` shares the unread count and latest five notifications globally:

```php
'notifications' => fn () => $request->user()
    ? AppNotification::query()
        ->where('user_id', $request->user()->id)
        ->latest()
        ->limit(5)
        ->get(['id', 'title', 'message', 'type', 'action_url', 'is_read', 'read_at', 'created_at'])
    : [],

'notification_unread_count' => fn () => $request->user()
    ? AppNotification::query()
        ->where('user_id', $request->user()->id)
        ->where('is_read', false)
        ->count()
    : 0,
```

Frontend shared type:

```ts
export interface SharedData {
    notifications?: NotificationItem[];
    notification_unread_count?: number;
}

export interface NotificationItem {
    id: number;
    type: string;
    title: string;
    message: string;
    action_url?: string | null;
    is_read: boolean;
    read_at?: string | null;
    created_at: string;
}
```

## Sidebar UI And Icon Positioning

The sidebar reads the unread count from Inertia:

```tsx
const { auth, notification_unread_count } = usePage<SharedData>().props;
```

The notification nav item is added to the account footer:

```tsx
{ title: 'Notifications', url: '/notifications', icon: Bell, badgeCount: notification_unread_count }
```

Rendering pattern from `NavFooter`:

```tsx
<SidebarMenuButton asChild isActive={item.url === page.url} className="cursor-pointer text-foreground/70 hover:text-foreground">
    <Link href={item.url} prefetch>
        {item.icon && <item.icon className="h-5 w-5" />}
        <span>{item.title}</span>
        {item.badgeCount ? (
            <Badge className="ml-auto rounded-full bg-primary text-primary-foreground">
                {item.badgeCount}
            </Badge>
        ) : null}
    </Link>
</SidebarMenuButton>
```

Positioning details:

- The bell icon sits at the start of the row with `h-5 w-5`.
- The label follows the icon in the normal flex row.
- The unread badge uses `ml-auto`, which pushes it to the far right edge of the menu item.
- The badge is hidden when the count is `0`, `null`, or `undefined`.
- The sidebar button base class already supplies `flex w-full items-center gap-2 overflow-hidden rounded-md p-2`.
- Collapsed icon mode hides text and footer badge through the sidebar layout behavior.

## Notification Center UI

Page: `resources/js/pages/notifications/index.tsx`

Layout:

- `PlatformLayout` wraps the page.
- Top section uses a two-column grid on large screens: metrics card plus inbox posture card.
- Main feed is a table card with toolbar filters and pagination.

Key icons:

- Page metrics: `BellRing`, `MailOpen`, `CircleCheck`, `TimerReset`.
- Row icon: `MessageSquareDot`.
- Empty state: `BellRing`.

Row icon positioning:

```tsx
<div className="flex items-start gap-3">
    <div className="mt-0.5 rounded-lg border border-border/70 bg-muted/35 p-2">
        <MessageSquareDot className="size-4" />
    </div>
    <div className="space-y-1">
        <div className="font-medium">{notification.title}</div>
        <div className="max-w-xl text-sm leading-6 text-muted-foreground">
            {notification.message}
        </div>
    </div>
</div>
```

Positioning details:

- `items-start` aligns the icon with the top of the title block.
- `gap-3` creates consistent spacing between icon chip and text.
- `mt-0.5` optically aligns the icon chip with the first text line.
- The icon chip uses `rounded-lg border border-border/70 bg-muted/35 p-2`.
- The icon itself uses `size-4`.

Metric card icon positioning:

```tsx
<div className="flex items-start justify-between gap-3">
    <div className="space-y-2">...</div>
    <div className="rounded-lg border border-border/70 bg-background p-2">
        <Icon className="size-4" />
    </div>
</div>
```

This places each metric icon in a small bordered chip at the top-right of the card.

## Actions In The Feed

Per row:

- If `action_url` exists, show `Open related item`.
- The link goes to `route('notifications.open', notification.id)` so opening also marks it read.
- The row actions menu includes `Open` when `action_url` exists.
- The row actions menu includes `Mark as read` only when `is_read` is false.

Bulk action:

```tsx
<Button
    type="button"
    variant="outline"
    onClick={() => router.patch(route('notifications.read-all'))}
    disabled={stats.unread === 0}
>
    Mark all read
</Button>
```

## Toast Setup

Sonner is mounted once in `resources/js/app.tsx`:

```tsx
root.render(
    <>
        <App {...props} />
        <Toaster richColors position="top-right" />
    </>,
);
```

Reusable Sonner theme:

```tsx
<Sonner
    theme={theme as ToasterProps["theme"]}
    className="toaster group"
    icons={{
        success: <CircleCheck className="h-4 w-4" />,
        info: <Info className="h-4 w-4" />,
        warning: <TriangleAlert className="h-4 w-4" />,
        error: <OctagonX className="h-4 w-4" />,
        loading: <LoaderCircle className="h-4 w-4 animate-spin" />,
    }}
    toastOptions={{
        classNames: {
            toast: "group toast group-[.toaster]:bg-[#14417A] group-[.toaster]:text-white group-[.toaster]:border-[#0F2E52] group-[.toaster]:shadow-lg dark:group-[.toaster]:bg-[#0F2E52] dark:group-[.toaster]:text-white dark:group-[.toaster]:border-[#14417A]",
            description: "group-[.toast]:text-white/80",
            actionButton: "group-[.toast]:bg-white group-[.toast]:text-[#0F2E52]",
            cancelButton: "group-[.toast]:bg-white/10 group-[.toast]:text-white",
            icon: "group-[.toast]:text-white",
        },
    }}
/>
```

Toast icon positioning:

- Toast icons are passed through Sonner's `icons` prop.
- Each icon is `h-4 w-4`.
- Loading adds `animate-spin`.
- The toast appears in the top-right because the mounted Toaster uses `position="top-right"`.

## Tests To Port

Keep these behavior tests:

- A user can mark all their notifications as read.
- Mark all read does not affect another user's notifications.
- Opening a notification marks it read.
- Opening redirects to `action_url`.

## Files To Copy Or Recreate

- `app/Models/AppNotification.php`
- `app/Services/AppNotificationService.php`
- `app/Http/Controllers/AppNotificationController.php`
- `app/Policies/AppNotificationPolicy.php`
- Notification migrations
- Notification routes
- Inertia shared props for `notifications` and `notification_unread_count`
- `resources/js/pages/notifications/index.tsx`
- Sidebar `badgeCount` support in `NavItem` and `NavFooter`
- `resources/js/components/ui/sonner.tsx`
- Root `<Toaster richColors position="top-right" />`
