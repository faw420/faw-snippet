import { Outlet } from 'react-router';
import Navbar from './Navbar';

function AdminLayout() {
	return (
		<div className="app-layout">
			<Navbar />

			<main className="workspace">
				<div className="page-container">
					<Outlet />
				</div>
			</main>
		</div>
	);
}

export default AdminLayout;