<x-layouts.director-linkages title="My Profile | Director Linkages">
    <x-admin.profile-page
        :user="$user"
        :dashboard-route="route('director-linkages.reports')"
        dashboard-label="Reports"
        photo-hint="Upload a photo for your Director Linkages account."
    />
</x-layouts.director-linkages>
