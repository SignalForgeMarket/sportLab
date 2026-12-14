import { Form, Head } from '@inertiajs/react';
import { KeyRound, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { ComponentProps } from 'react';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
import { useT } from '@/components/analysis/i18n';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/admin/users';

export type ManagedUser = {
    id: number;
    name: string;
    email: string;
    is_admin: boolean;
    verified: boolean;
    two_factor: boolean;
    created_at: string | null;
    is_self: boolean;
};

export default function Users({ users }: { users: ManagedUser[] }) {
    const { t, language } = useT();
    const [search, setSearch] = useState('');
    const needle = search.trim().toLowerCase();
    const shown = users.filter((user) =>
        `${user.name} ${user.email}`.toLowerCase().includes(needle),
    );
    const date = (value: string | null) =>
        value
            ? new Date(value).toLocaleDateString(
                  language === 'es' ? 'es-ES' : 'en-US',
                  { day: 'numeric', month: 'short', year: 'numeric' },
              )
            : '—';

    return (
        <>
            <Head title={t('Users')} />

            <div className="space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={t('Users')}
                        description={t(
                            'Create users, change their role and reset their password.',
                        )}
                    />
                    <UserDialog />
                </div>

                <Input
                    type="search"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    placeholder={t('Search by name or email')}
                    aria-label={t('Search by name or email')}
                    className="max-w-sm"
                />

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-3 font-medium">
                                    {t('Name')}
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    {t('Email')}
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    {t('Role')}
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    {t('Email verified')}
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    {t('Two-factor')}
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    {t('Created')}
                                </th>
                                <th className="px-4 py-3">
                                    <span className="sr-only">
                                        {t('Actions')}
                                    </span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {shown.map((user) => (
                                <tr
                                    key={user.id}
                                    className="border-t"
                                    data-test={`user-${user.id}`}
                                >
                                    <td className="px-4 py-3 font-medium">
                                        {user.name}
                                        {user.is_self && (
                                            <span className="ml-2 text-xs text-muted-foreground">
                                                ({t('you')})
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3">{user.email}</td>
                                    <td className="px-4 py-3">
                                        <Badge
                                            variant={
                                                user.is_admin
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {user.is_admin
                                                ? t('Admin')
                                                : t('User')}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3">
                                        {user.verified ? t('Yes') : t('No')}
                                    </td>
                                    <td className="px-4 py-3">
                                        {user.two_factor ? t('On') : t('Off')}
                                    </td>
                                    <td className="px-4 py-3 whitespace-nowrap">
                                        {date(user.created_at)}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex justify-end gap-1">
                                            <UserDialog user={user} />
                                            <PasswordDialog user={user} />
                                            <DeleteDialog user={user} />
                                        </div>
                                    </td>
                                </tr>
                            ))}
                            {shown.length === 0 && (
                                <tr className="border-t">
                                    <td
                                        colSpan={7}
                                        className="px-4 py-6 text-center text-muted-foreground"
                                    >
                                        {t('No user matches the search.')}
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

/**
 * A small icon button. It passes every other prop on to the button, so a
 * DialogTrigger (asChild) can attach its click handler and ref.
 */
function IconButton({
    label,
    icon: Icon,
    ...props
}: ComponentProps<typeof Button> & {
    label: string;
    icon: typeof Pencil;
}) {
    return (
        <Button
            variant="ghost"
            size="icon"
            title={label}
            aria-label={label}
            {...props}
        >
            <Icon className="size-4" />
        </Button>
    );
}

/** Create a user, or edit one when a user is given. */
function UserDialog({ user }: { user?: ManagedUser }) {
    const { t } = useT();
    const [open, setOpen] = useState(false);
    const editing = user !== undefined;
    const action = editing
        ? UserController.update.form(user.id)
        : UserController.store.form();

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                {editing ? (
                    <IconButton label={t('Edit')} icon={Pencil} />
                ) : (
                    <Button data-test="new-user-button">
                        <Plus className="size-4" />
                        {t('New user')}
                    </Button>
                )}
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    {editing ? t('Edit user') : t('New user')}
                </DialogTitle>
                <DialogDescription>
                    {editing
                        ? t('Change the name, the email or the role.')
                        : t('The user signs in with this email and password.')}
                </DialogDescription>

                <Form
                    {...action}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="user-name">{t('Name')}</Label>
                                <Input
                                    id="user-name"
                                    name="name"
                                    defaultValue={user?.name}
                                    required
                                    autoComplete="off"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="user-email">{t('Email')}</Label>
                                <Input
                                    id="user-email"
                                    name="email"
                                    type="email"
                                    defaultValue={user?.email}
                                    required
                                    autoComplete="off"
                                />
                                <InputError message={errors.email} />
                            </div>

                            {!editing && <PasswordFields errors={errors} />}

                            <div className="flex items-center gap-2">
                                {user?.is_self ? (
                                    <>
                                        <input
                                            type="hidden"
                                            name="is_admin"
                                            value="1"
                                        />
                                        <Checkbox
                                            id="user-admin"
                                            checked
                                            disabled
                                        />
                                    </>
                                ) : (
                                    <Checkbox
                                        id="user-admin"
                                        name="is_admin"
                                        value="1"
                                        defaultChecked={user?.is_admin}
                                    />
                                )}
                                <Label htmlFor="user-admin">
                                    {t('Administrator')}
                                </Label>
                            </div>
                            <InputError message={errors.is_admin} />

                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="user-verified"
                                    name="verified"
                                    value="1"
                                    defaultChecked={user?.verified ?? true}
                                />
                                <Label htmlFor="user-verified">
                                    {t('Email verified')}
                                </Label>
                            </div>

                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button variant="secondary" type="button">
                                        {t('Cancel')}
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-test="save-user-button"
                                >
                                    {editing ? t('Save') : t('Create')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function PasswordFields({ errors }: { errors: Record<string, string> }) {
    const { t } = useT();

    return (
        <>
            <div className="grid gap-2">
                <Label htmlFor="user-password">{t('Password')}</Label>
                <PasswordInput
                    id="user-password"
                    name="password"
                    required
                    autoComplete="new-password"
                />
                <InputError message={errors.password} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="user-password-confirmation">
                    {t('Confirm password')}
                </Label>
                <PasswordInput
                    id="user-password-confirmation"
                    name="password_confirmation"
                    required
                    autoComplete="new-password"
                />
            </div>
        </>
    );
}

function PasswordDialog({ user }: { user: ManagedUser }) {
    const { t } = useT();
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <IconButton label={t('Reset password')} icon={KeyRound} />
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('Reset password')}</DialogTitle>
                <DialogDescription>
                    {user.email}.{' '}
                    {user.is_self
                        ? t('This is your own password.')
                        : t(
                              'The user is signed out of every device and must use the new password.',
                          )}
                </DialogDescription>

                <Form
                    {...UserController.password.form(user.id)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    resetOnSuccess
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <PasswordFields errors={errors} />
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button variant="secondary" type="button">
                                        {t('Cancel')}
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-test="reset-password-button"
                                >
                                    {t('Reset password')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function DeleteDialog({ user }: { user: ManagedUser }) {
    const { t } = useT();
    const [open, setOpen] = useState(false);

    if (user.is_self) {
        return <IconButton label={t('Delete')} icon={Trash2} disabled />;
    }

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <IconButton label={t('Delete')} icon={Trash2} />
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('Delete user')}</DialogTitle>
                <DialogDescription>
                    {user.email}.{' '}
                    {t(
                        'The account, its favorites and its passkeys are deleted. This cannot be undone.',
                    )}
                </DialogDescription>

                <Form
                    {...UserController.destroy.form(user.id)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                >
                    {({ processing }) => (
                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button variant="secondary" type="button">
                                    {t('Cancel')}
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={processing}
                                data-test="delete-user-confirm"
                            >
                                {t('Delete user')}
                            </Button>
                        </DialogFooter>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

Users.layout = {
    breadcrumbs: [{ title: 'Users', href: index() }],
};
