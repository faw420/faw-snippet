import { NavLink } from 'react-router';
import './navbar.css';

function Navbar() {
	return (
		<nav className="app-navbar">

			<div className="navbar-brand">
				<div className="brand-logo">F</div>
				<strong>FAW Snippet</strong>
			</div>

			<div className="navbar-links">

				<NavLink
					to="/snippets"
					className={({ isActive }) =>
						isActive ? 'nav-link active' : 'nav-link'
					}
				>
					Snippets
				</NavLink>

				<NavLink
					to="/components"
					className={({ isActive }) =>
						isActive ? 'nav-link active' : 'nav-link'
					}
				>
					Components
				</NavLink>

				<NavLink
					to="/settings"
					className={({ isActive }) =>
						isActive ? 'nav-link active' : 'nav-link'
					}
				>
					Settings
				</NavLink>

			</div>

			<div className="navbar-version">
				v1.0
			</div>

		</nav>
	);
}

export default Navbar;