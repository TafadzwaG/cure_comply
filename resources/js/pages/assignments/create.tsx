import { SearchableMultiSelect, SearchableSelect } from '@/components/searchable-select';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PlatformLayout from '@/layouts/platform-layout';
import { User } from '@/types';
import { Link, useForm } from '@inertiajs/react';
import { AlarmClock, BookMarked, PanelRightClose, PanelRightOpen, Plus, ShieldCheck, UserCheck } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

const GUIDE_STORAGE_KEY = 'assignments.create.showGuide';

export default function AssignmentsCreate({
    courses,
    users,
    tenants = [],
    departments = [],
    isSuperAdmin = false,
}: {
    courses: Array<{ id: number; title: string }>;
    users: User[];
    tenants?: Array<{ id: number; name: string }>;
    departments?: Array<{ id: number; tenant_id: number; name: string; member_count: number }>;
    isSuperAdmin?: boolean;
}) {
    const form = useForm<{
        tenant_id: string;
        course_id: string;
        assigned_to_user_ids: string[];
        department_ids: string[];
        due_date: string;
    }>({
        tenant_id: '',
        course_id: '',
        assigned_to_user_ids: [],
        department_ids: [],
        due_date: '',
    });

    const [showGuide, setShowGuide] = useState(true);

    useEffect(() => {
        setShowGuide(window.localStorage.getItem(GUIDE_STORAGE_KEY) !== 'hidden');
    }, []);

    const toggleGuide = () => {
        const next = !showGuide;
        setShowGuide(next);
        window.localStorage.setItem(GUIDE_STORAGE_KEY, next ? 'shown' : 'hidden');
    };

    const tenantOptions = useMemo(() => new Map(tenants.map((tenant) => [tenant.id, tenant.name])), [tenants]);
    const filteredUsers = useMemo(() => {
        if (!isSuperAdmin) {
            return users;
        }

        if (!form.data.tenant_id) {
            return [];
        }

        return users.filter((user) => String(user.tenant_id) === form.data.tenant_id);
    }, [form.data.tenant_id, isSuperAdmin, users]);

    const filteredDepartments = useMemo(() => {
        if (!isSuperAdmin) {
            return departments;
        }

        return form.data.tenant_id ? departments.filter((department) => String(department.tenant_id) === form.data.tenant_id) : [];
    }, [departments, form.data.tenant_id, isSuperAdmin]);

    const needsCompany = isSuperAdmin && !form.data.tenant_id;
    const assigneeError =
        form.errors.assigned_to_user_ids ??
        form.errors.department_ids ??
        Object.entries(form.errors).find(([key]) => key.startsWith('assigned_to_user_ids.') || key.startsWith('department_ids.'))?.[1];
    const selectedCount = form.data.assigned_to_user_ids.length;
    const departmentCount = form.data.department_ids.length;

    const guidanceItems = [
        {
            title: 'Course is linked to the employee',
            description: 'The assignee sees the training workload inside their dashboard and player flow.',
            icon: UserCheck,
            iconClassName: 'bg-[#14417A]/5 text-[#14417A] border border-[#14417A]/10',
        },
        {
            title: 'Due date drives monitoring',
            description: 'The deadline is used for upcoming and overdue tracking in reports and dashboards.',
            icon: AlarmClock,
            iconClassName: 'bg-muted/30 text-[#14417A] border border-border/60',
        },
        {
            title: 'Completion flows are enabled',
            description: 'Lesson progress and assignment status can update as the course is completed.',
            icon: BookMarked,
            iconClassName: 'bg-muted/30 text-[#14417A] border border-border/60',
        },
        {
            title: 'Tenant rules remain enforced',
            description: 'Only users in the current tenant can be assigned through this form.',
            icon: ShieldCheck,
            iconClassName: 'bg-muted/30 text-[#14417A] border border-border/60',
        },
    ];

    return (
        <PlatformLayout>
            <div className="space-y-6">
                <Card className="border-border/60 rounded-md shadow-none">
                    <CardContent className="brand-gradient rounded-md px-4 py-3 text-white">
                        <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                            <div className="max-w-2xl space-y-1">
                                <div className="inline-flex items-center rounded-md border border-white/20 bg-white/10 px-2 py-0.5 text-[10px] font-medium text-white">
                                    Assignment Builder
                                </div>
                                <h1 className="text-lg font-semibold tracking-tight">Assign training</h1>
                                <p className="text-sm text-white/80">Allocate a course to an employee and define the expected completion date.</p>
                            </div>

                            <div className="flex flex-wrap gap-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={toggleGuide}
                                    aria-pressed={showGuide}
                                    size="sm"
                                    className="rounded-md border-white/20 bg-white/10 text-white hover:bg-white/15 hover:text-white"
                                >
                                    {showGuide ? <PanelRightClose className="mr-2 h-4 w-4" /> : <PanelRightOpen className="mr-2 h-4 w-4" />}
                                    {showGuide ? 'Hide guide' : 'Show guide'}
                                </Button>
                                <Button asChild variant="outline" size="sm"
                                    className="rounded-md border-white/20 bg-white/10 text-white hover:bg-white/15">
                                    <Link href={route('assignments.index')}>Back to Assignments</Link>
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <div className={showGuide ? 'grid gap-6 xl:grid-cols-[1.2fr_0.8fr]' : 'grid gap-6'}>
                    <Card className="border-border/60 rounded-md shadow-none">
                        <CardHeader className="border-border/60 border-b">
                            <CardTitle className="text-base font-medium">Assignment Details</CardTitle>
                            <CardDescription>
                                Select the course, then the employees or departments who should take it, and a due date.
                            </CardDescription>
                        </CardHeader>

                        <CardContent className="space-y-5 p-6">
                            {isSuperAdmin && (
                                <div className="space-y-2">
                                    <Label htmlFor="tenant_id">Company</Label>
                                    <SearchableSelect
                                        id="tenant_id"
                                        value={form.data.tenant_id}
                                        onValueChange={(value) => {
                                            form.setData((data) => ({ ...data, tenant_id: value, assigned_to_user_ids: [], department_ids: [] }));
                                        }}
                                        options={tenants.map((tenant) => ({ value: String(tenant.id), label: tenant.name }))}
                                        placeholder="Select company"
                                        searchPlaceholder="Search companies..."
                                        emptyText="No companies found."
                                        className="border-border/60"
                                    />
                                    {form.errors.tenant_id ? <p className="text-destructive text-sm">{form.errors.tenant_id}</p> : null}
                                </div>
                            )}

                            <div className="space-y-2">
                                <Label htmlFor="course_id">Course</Label>
                                <SearchableSelect
                                    id="course_id"
                                    value={form.data.course_id}
                                    onValueChange={(value) => form.setData('course_id', value)}
                                    options={courses.map((course) => ({ value: String(course.id), label: course.title }))}
                                    placeholder="Select course"
                                    searchPlaceholder="Search courses..."
                                    emptyText="No courses found."
                                    className="border-border/60"
                                />
                                {form.errors.course_id ? <p className="text-destructive text-sm">{form.errors.course_id}</p> : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="assigned_to_user_ids">Employees</Label>
                                <SearchableMultiSelect
                                    id="assigned_to_user_ids"
                                    values={form.data.assigned_to_user_ids}
                                    onValuesChange={(values) => form.setData('assigned_to_user_ids', values)}
                                    options={filteredUsers.map((user) => ({
                                        value: String(user.id),
                                        label: user.name,
                                        description: [user.email, isSuperAdmin && user.tenant_id ? tenantOptions.get(user.tenant_id) : null]
                                            .filter(Boolean)
                                            .join(' · '),
                                    }))}
                                    noun="employee"
                                    placeholder={needsCompany ? 'Select company first' : 'Select employees'}
                                    searchPlaceholder="Search by name or email..."
                                    emptyText="No employees found."
                                    disabled={needsCompany}
                                    className="border-border/60"
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="department_ids">Departments</Label>
                                <SearchableMultiSelect
                                    id="department_ids"
                                    values={form.data.department_ids}
                                    onValuesChange={(values) => form.setData('department_ids', values)}
                                    options={filteredDepartments.map((department) => ({
                                        value: String(department.id),
                                        label: department.name,
                                        description: `${department.member_count} member${department.member_count === 1 ? '' : 's'}`,
                                    }))}
                                    noun="department"
                                    placeholder={needsCompany ? 'Select company first' : 'Select departments (optional)'}
                                    searchPlaceholder="Search departments..."
                                    emptyText="No departments found."
                                    disabled={needsCompany}
                                    className="border-border/60"
                                />
                                <p className="text-muted-foreground text-xs">
                                    Every active member of a selected department gets the course. Anyone who already has it open is skipped.
                                </p>
                                {assigneeError ? <p className="text-destructive text-sm">{assigneeError}</p> : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="due_date">Due date</Label>
                                <Input
                                    id="due_date"
                                    type="date"
                                    value={form.data.due_date}
                                    onChange={(e) => form.setData('due_date', e.target.value)}
                                    className="border-border/60 rounded-md"
                                />
                                {form.errors.due_date ? <p className="text-destructive text-sm">{form.errors.due_date}</p> : null}
                            </div>

                            <div className="border-border/60 bg-muted/20 rounded-md border p-4">
                                <div className="flex items-start gap-3">
                                    <div className="flex h-9 w-9 items-center justify-center rounded-md border border-[#14417A]/10 bg-[#14417A]/5">
                                        <UserCheck className="h-4 w-4 text-[#14417A]" />
                                    </div>
                                    <div className="space-y-1">
                                        <p className="text-sm font-medium">Assignment note</p>
                                        <p className="text-muted-foreground text-sm">
                                            New assignments will appear in each employee's training workflow and contribute to progress tracking. Each
                                            assignment's tenant is taken from its employee to keep reporting and dashboards tenant-safe.
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center gap-3 pt-1">
                                <Button
                                    type="button"
                                    disabled={form.processing}
                                    onClick={() => form.post(route('assignments.store'))}
                                    className="rounded-md bg-[#14417A] text-white hover:bg-[#0F2E52]"
                                >
                                    <Plus className="mr-2 h-4 w-4" />
                                    {form.processing
                                        ? 'Assigning...'
                                        : departmentCount > 0
                                          ? 'Assign training'
                                          : selectedCount > 1
                                            ? `Assign to ${selectedCount} employees`
                                            : 'Create Assignment'}
                                </Button>

                                <Button asChild variant="outline" className="border-border/60 rounded-md">
                                    <Link href={route('assignments.index')}>Cancel</Link>
                                </Button>
                            </div>
                        </CardContent>
                    </Card>

                    {showGuide ? (
                        <div className="space-y-6">
                            <Card className="border-border/60 rounded-md shadow-none">
                                <CardHeader className="border-border/60 border-b">
                                    <CardTitle className="text-base font-medium">What happens next</CardTitle>
                                    <CardDescription>Assignments connect people to courses and feed dashboard progress metrics.</CardDescription>
                                </CardHeader>

                                <CardContent className="space-y-3 p-6">
                                    {guidanceItems.map((item) => {
                                        const Icon = item.icon;

                                        return (
                                            <div key={item.title} className="border-border/60 flex items-start gap-3 rounded-md border p-4">
                                                <div className={`flex h-9 w-9 items-center justify-center rounded-md ${item.iconClassName}`}>
                                                    <Icon className="h-4 w-4" />
                                                </div>

                                                <div className="space-y-1">
                                                    <p className="text-sm font-medium">{item.title}</p>
                                                    <p className="text-muted-foreground text-sm">{item.description}</p>
                                                </div>
                                            </div>
                                        );
                                    })}
                                </CardContent>
                            </Card>

                            <Card className="border-border/60 rounded-md shadow-none">
                                <CardContent className="p-6">
                                    <div className="flex items-start gap-3">
                                        <div className="flex h-9 w-9 items-center justify-center rounded-md border border-[#14417A]/10 bg-[#14417A]/5">
                                            <ShieldCheck className="h-4 w-4 text-[#14417A]" />
                                        </div>

                                        <div className="space-y-1">
                                            <p className="text-sm font-medium">Recommended workflow</p>
                                            <p className="text-muted-foreground text-sm">
                                                Choose the course first, assign the correct employee, then set a realistic deadline for monitoring and
                                                follow-up.
                                            </p>
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                        </div>
                    ) : null}
                </div>
            </div>
        </PlatformLayout>
    );
}
